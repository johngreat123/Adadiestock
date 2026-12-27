<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\Lease;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shop;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ActivityLogger;
use App\Services\MailCenter;
use App\Services\ShopService;
use App\Support\ApiResponse;
use App\Support\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/**
 * The person's own account: confirm the email with a 6-digit code, take a
 * copy of everything they have, or close the account. Sending data by
 * email, the copy and closing need a confirmed email.
 */
class AccountController extends Controller
{
    public const MINUTES = 10;

    /** Seconds before another code can be asked for. */
    public const RESEND_SECONDS = 30;

    public const MAX_TRIES = 5;

    public const MAX_SENDS = 5;

    public function sendCode(Request $request, MailCenter $mail, ActivityLogger $logger): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return ApiResponse::ok(['verified' => true, 'resend_in' => 0]);
        }
        if (! filled($user->email)) {
            throw new BusinessRuleException('Add an email address first.', 'EMAIL_REQUIRED', 422);
        }
        $key = self::key($user);
        $data = (array) Cache::get($key, []);
        $wait = self::RESEND_SECONDS - (now()->getTimestamp() - (int) ($data['sent_at'] ?? 0));
        if ($wait > 0) {
            return ApiResponse::error("A code was just sent. Ask again in {$wait} seconds.", 'CODE_JUST_SENT', 429, ['resend_in' => [(string) $wait]]);
        }
        if (($data['sends'] ?? 0) >= self::MAX_SENDS) {
            return ApiResponse::error('Too many codes. Try again in an hour.', 'TOO_MANY_CODES', 429);
        }
        $code = (string) random_int(100000, 999999);
        $error = $mail->verifyCode($user, $code, self::MINUTES);
        if ($error !== null && app()->isProduction()) {
            throw new BusinessRuleException("The code could not be emailed: {$error}", 'MAIL_FAILED', 503);
        }
        self::remember($user, $code, $data);
        $logger->log('auth.email_code_sent', $user, actor: $user);

        return ApiResponse::ok(['verified' => false, 'sent_to' => self::mask((string) $user->email), 'minutes' => self::MINUTES, 'resend_in' => self::RESEND_SECONDS]
            + (app()->isProduction() ? [] : ['local_code' => $code]));
    }

    public function verify(Request $request, ActivityLogger $logger): JsonResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'digits:6']])['code'];
        /** @var User $user */
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $key = self::key($user);
            $data = (array) Cache::get($key, []);
            if (! isset($data['hash']) || now()->getTimestamp() > (int) $data['expires']) {
                throw new BusinessRuleException('That code has run out. Ask for a new one.', 'CODE_EXPIRED', 422);
            }
            if (($data['tries'] ?? 0) >= self::MAX_TRIES) {
                throw new BusinessRuleException('Too many wrong tries. Ask for a new code.', 'TOO_MANY_TRIES', 429);
            }
            if (! Hash::check($code, $data['hash'])) {
                Cache::put($key, ['tries' => ($data['tries'] ?? 0) + 1] + $data, now()->addHour());
                throw new BusinessRuleException('That code is not right. Use the newest code from the email.', 'CODE_WRONG', 422);
            }
            Cache::forget($key);
            $user->forceFill(['email_verified_at' => now()])->save();
            $logger->log('auth.email_verified', $user, actor: $user);
        }

        return ApiResponse::ok(['user' => new MeResource($user->fresh())]);
    }

    /** A copy of everything the person has: account, shop, products, stock, sales, credit sales and their activity. */
    public function export(Request $request, ActivityLogger $logger): Response
    {
        /** @var User $user */
        $user = $request->user();
        self::needsVerified($user);
        $owner = CurrentShop::shop()?->owner_id === $user->id;
        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['id', 'name', 'email', 'phone', 'role', 'created_at', 'last_login_at', 'email_verified_at']) + ['email_prefs' => $user->emailPrefs()],
            'shop' => CurrentShop::shop()?->only(['id', 'name', 'created_at']),
        ];
        if (CurrentShop::shop() !== null) {
            $data += [
                'categories' => Category::query()->orderBy('id')->get(),
                'products' => Product::query()->orderBy('id')->get(),
                'stock_added' => GoodsReceipt::query()->with('items')->orderBy('id')->get(),
                'stock_adjustments' => StockAdjustment::query()->orderBy('id')->get(),
                'sales' => Sale::query()->with('items')->when(! $owner, fn ($q) => $q->where('sold_by', $user->id))->orderBy('id')->get(),
                'returns' => SaleReturn::query()->orderBy('id')->get(),
                'credit_sales' => Lease::query()->with(['items', 'payments'])->orderBy('id')->get(),
            ];
        }
        $data['activity'] = ActivityLog::query()->where('user_id', $user->id)->orderBy('id')
            ->get(['id', 'action', 'subject_type', 'subject_id', 'new_values', 'created_at']);
        $logger->log('account.exported', $user, actor: $user);

        $name = 'shopstock-my-data-'.now()->format('Y-m-d').'.json';

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Close the account for good. The person's own shop goes with it
     * (products, stock, sales). Needs the password and a confirmed email.
     */
    public function destroy(Request $request, AccountService $accounts, ShopService $shops): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:255'], 'confirm' => ['required', 'string', 'in:DELETE']]);
        /** @var User $user */
        $user = $request->user();
        self::needsVerified($user);
        if ($user->role === Role::Developer) {
            throw new BusinessRuleException('The developer account cannot be closed here.', 'NOT_ALLOWED', 403);
        }
        if (! Hash::check($data['password'], (string) $user->password)) {
            return ApiResponse::error('That password is not right.', 'VALIDATION_FAILED', 422, ['password' => ['That password is not right.']]);
        }
        $shop = $user->shop_id ? Shop::query()->find($user->shop_id) : null;
        if ($shop !== null && $shop->owner_id === $user->id) {
            $shops->remove($user, $shop);
        }
        $accounts->remove($user, $user);

        return ApiResponse::ok(['closed' => true]);
    }

    private static function needsVerified(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            throw new BusinessRuleException('Confirm your email first: we send a 6-digit code to it.', 'EMAIL_UNVERIFIED', 403);
        }
    }

    /**
     * A fresh code for the welcome email, so a new person can confirm their
     * email straight from it. Counts as a send (the 30-second wait applies).
     */
    public static function issueCode(User $user): string
    {
        $code = (string) random_int(100000, 999999);
        self::remember($user, $code, (array) Cache::get(self::key($user), []));

        return $code;
    }

    /** @param  array<string, mixed>  $data */
    private static function remember(User $user, string $code, array $data): void
    {
        Cache::put(self::key($user), ['hash' => Hash::make($code), 'expires' => now()->addMinutes(self::MINUTES)->getTimestamp(), 'sent_at' => now()->getTimestamp(), 'sends' => ($data['sends'] ?? 0) + 1, 'tries' => 0], now()->addHour());
    }

    private static function key(User $user): string
    {
        return 'shopstock:email-verify:'.$user->id.':'.sha1((string) $user->email);
    }

    private static function mask(string $email): string
    {
        [$a, $d] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($a, 0, 2).str_repeat('•', max(1, mb_strlen($a) - 2)).'@'.$d;
    }
}
