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
use App\Support\MailSettings;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use LogicException;
use Throwable;

/**
 * Sign-up. Everyone who registers gets their own account and their own shop
 * and is signed in at once; nobody sees anyone else's shop. The first
 * sign-up also sets the site up (tables, roles, the built-in developer
 * login from DEVELOPER_EMAIL / DEVELOPER_PASSWORD in .env).
 *
 * After signing up the person gets a welcome email with a code to confirm
 * their email, and the support mailbox gets a "new sign-up" email.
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
            return $this->later($data, $request, $logger);
        }

        $lock = Cache::lock('shopstock:register', 60);
        if (! $lock->get()) {
            return ApiResponse::error('Sign-up is already in progress. Try again in a minute.', 'SETUP_BUSY', 409);
        }
        try {
            $owner = $this->installer->registerOwner($data);
            self::creditInvite($owner, $request->input('invite'));
        } catch (LogicException) {
            // Someone set the site up a moment earlier: this is an ordinary sign-up.
            return $this->later($data, $request, $logger);
        } catch (Throwable $e) {
            return self::failed($e);
        } finally {
            $lock->release();
        }

        return $this->welcome($owner, $request, $logger, ['first' => true]);
    }

    /**
     * A sign-up once the site is set up: their own shop, signed in at once.
     * The number of sign-ups an hour is capped against floods.
     *
     * @param  array<string, mixed>  $data
     */
    private function later(array $data, Request $request, ActivityLogger $logger): JsonResponse
    {
        $email = mb_strtolower(trim((string) $data['email']));
        $taken = ['email' => 'This email already has an account. Sign in, or use Forgot password.', 'phone' => 'This phone number already has an account. Sign in, or use Forgot password.'];
        if (User::query()->where('email', $email)->exists()) {
            return ApiResponse::error($taken['email'], 'ACCOUNT_EXISTS', 422, ['email' => [$taken['email']]]);
        }
        if (User::query()->where('phone', Phone::normalize((string) $data['phone']))->exists()) {
            return ApiResponse::error($taken['phone'], 'ACCOUNT_EXISTS', 422, ['phone' => [$taken['phone']]]);
        }
        $lastHour = User::query()->where('role', Role::Seller->value)->where('created_at', '>=', now()->subHour())->count();
        if ($lastHour >= (int) config('shopstock.signup.max_per_hour', 30)) {
            return ApiResponse::error('Many people are signing up right now. Please try again in an hour.', 'SIGNUP_FULL', 429);
        }

        try {
            $user = $this->installer->registerSeller($data);
            self::creditInvite($user, $request->input('invite'));
        } catch (Throwable $e) {
            return self::failed($e);
        }
        app(Notifier::class)->send('user.signed_up', "{$user->name} signed up", ($user->shop?->name ? "Shop: {$user->shop->name}. " : '')."{$user->email} can use the app now.", "/support?user={$user->id}#users", [Role::Developer]);

        return $this->welcome($user, $request, $logger, []);
    }

    /**
     * Signed in at once: the welcome email (with the code that confirms the
     * email), the alert to the support mailbox and a sign-in token.
     *
     * @param  array<string, mixed>  $extra
     */
    private function welcome(User $user, Request $request, ActivityLogger $logger, array $extra): JsonResponse
    {
        $logger->log('auth.registered', $user, new: ['ip' => $request->ip()] + $extra, actor: $user);
        $mail = app(MailCenter::class);
        $mail->welcome($user, MailSettings::enabled('welcome') && filled($user->email) ? AccountController::issueCode($user) : null);
        $mail->signupAlert($user, $request->ip());

        $minutes = config('sanctum.expiration');
        $expiresAt = $minutes ? now()->addMinutes((int) $minutes) : null;
        $token = $user->createToken('web', ['*'], $expiresAt);
        $user->forceFill(['last_login_at' => now()])->save();

        return ApiResponse::ok([
            'pending' => false,
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt?->toIso8601String(),
            'user' => new MeResource($user->fresh()),
        ], status: 201);
    }

    private static function failed(Throwable $e): JsonResponse
    {
        report($e);
        // Details go to the log, never to the browser (they can reveal the server).
        $detail = app()->isProduction() ? 'Please try again, or contact support.' : $e->getMessage();

        return ApiResponse::error('Sign-up failed. '.$detail, 'SETUP_FAILED', 500);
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
