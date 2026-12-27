<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\MailCenter;
use App\Services\Notifier;
use App\Services\ShopInstaller;
use App\Support\ApiResponse;
use App\Support\InviteToken;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use LogicException;
use Throwable;

/**
 * Sign-up. The first person to register creates the shop (shop name, their
 * details, their own password) and is signed in at once; the built-in
 * developer login (DEVELOPER_EMAIL / DEVELOPER_PASSWORD in .env) is created
 * at the same time. Anyone who signs up later waits until the developer
 * approves them (Support → Users), so a stranger cannot get into the shop.
 */
class SetupController extends Controller
{
    public function __construct(private readonly ShopInstaller $installer) {}

    public function status(): JsonResponse
    {
        $first = ! $this->installer->hasOwner();
        // Server details only before the shop exists, and only failures.
        $requirements = $first ? $this->installer->requirements() : [];

        return ApiResponse::ok([
            'open' => true,
            'first' => $first,
            'requirements' => array_values(array_filter($requirements, fn ($r) => ! $r['ok'])),
            'ready' => collect($requirements)->every(fn ($r) => $r['ok']),
        ]);
    }

    public function run(Request $request, ActivityLogger $logger): JsonResponse
    {
        $first = ! $this->installer->hasOwner();

        // Bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return ApiResponse::ok(['pending' => true, 'name' => (string) $request->input('name')], status: 202);
        }

        $data = $request->validate([
            // Everyone names their own shop (nullable only for older app versions; they are asked after signing in).
            'shop' => [$first ? 'required' : 'nullable', 'string', 'min:2', 'max:80'],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                if (! Phone::isValid($value)) {
                    $fail('Enter a valid phone number, e.g. 024 123 4567.');
                }
            }],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::defaults()],
        ]);
        $devEmail = mb_strtolower(trim((string) config('shopstock.developer.email')));
        if ($devEmail !== '' && mb_strtolower(trim($data['email'])) === $devEmail) {
            return ApiResponse::error('Use your own email address.', 'VALIDATION_FAILED', 422, ['email' => ['Use your own email address.']]);
        }

        if (! $first) {
            return $this->pending($data, $logger);
        }

        $lock = Cache::lock('shopstock:register', 60);
        if (! $lock->get()) {
            return ApiResponse::error('Sign-up is already in progress. Try again in a minute.', 'SETUP_BUSY', 409);
        }
        try {
            $owner = $this->installer->registerOwner($data);
            self::creditInvite($owner, $request->input('invite'));
        } catch (LogicException) {
            // Someone created the shop a moment earlier: this sign-up waits for approval.
            return $this->pending($data, $logger);
        } catch (Throwable $e) {
            report($e);
            // Details go to the log, never to the browser (they can reveal the server).
            $detail = app()->isProduction() ? 'Please try again, or contact support.' : $e->getMessage();

            return ApiResponse::error('Sign-up failed. '.$detail, 'SETUP_FAILED', 500);
        } finally {
            $lock->release();
        }

        $logger->log('auth.registered', $owner, new: ['ip' => $request->ip(), 'first' => true], actor: $owner);
        app(MailCenter::class)->welcome($owner, pending: false);
        $minutes = config('sanctum.expiration');
        $expiresAt = $minutes ? now()->addMinutes((int) $minutes) : null;
        $token = $owner->createToken('web', ['*'], $expiresAt);
        $owner->forceFill(['last_login_at' => now()])->save();

        return ApiResponse::ok([
            'pending' => false,
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt?->toIso8601String(),
            'user' => new MeResource($owner->fresh()),
        ], status: 201);
    }

    /**
     * A later sign-up waits for approval. The answer is the same whether or
     * not the email is already used (nobody can find out who has an
     * account), and the number of waiting sign-ups is capped against floods.
     *
     * @param  array<string, mixed>  $data
     */
    private function pending(array $data, ActivityLogger $logger): JsonResponse
    {
        $answer = ApiResponse::ok(['pending' => true, 'name' => $data['name']], status: 202);
        $email = mb_strtolower(trim((string) $data['email']));

        if (User::query()->where('email', $email)->orWhere('phone', Phone::normalize((string) $data['phone']))->exists()) {
            return $answer;
        }
        $waiting = User::query()->where('is_active', false)->whereNull('last_login_at')->whereNull('removed_at')->count();
        if ($waiting >= (int) config('shopstock.signup.max_pending', 20)) {
            return ApiResponse::error('Sign-up is closed for now. Please contact support.', 'SIGNUP_FULL', 429);
        }

        $user = $this->installer->registerPending($data);
        self::creditInvite($user, request()->input('invite'));
        $logger->log('auth.registered', $user, new: ['ip' => request()->ip(), 'pending' => true], actor: $user);
        app(MailCenter::class)->welcome($user, pending: true);
        app(Notifier::class)->send('user.pending', "{$user->name} signed up", "{$user->email} is waiting for your approval.", "/support?user={$user->id}#users", [Role::Developer]);

        return $answer;
    }

    /** Signed up through someone's share link: remember who brought them. */
    private static function creditInvite(User $user, mixed $invite): void
    {
        $by = InviteToken::read(is_string($invite) ? $invite : null);
        if ($by !== null && $by !== $user->id && User::query()->whereKey($by)->whereNull('removed_at')->exists()) {
            $user->forceFill(['referred_by' => $by])->save();
        }
    }
}
