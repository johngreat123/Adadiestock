<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\MailCenter;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * "Forgot password?" by email only (there is no SMS): the person types the
 * email on their account, a 6-digit code goes there, and they type it in the
 * app with a new password. The code is stored
 * hashed, works for 15 minutes, once, and for at most 5 tries. The answer
 * never says whether an account exists.
 */
class PasswordResetController extends Controller
{
    public const MINUTES = 15;

    public const MAX_TRIES = 5;

    /** Seconds before another code can be asked for (the app counts down). */
    public const RESEND_SECONDS = 30;

    public function forgot(Request $request, MailCenter $mail, ActivityLogger $logger): JsonResponse
    {
        // Email only: a phone number would suggest a text message, and none is sent.
        $data = $request->validate(['login' => ['required', 'string', 'max:255', 'email']], [
            'login.email' => 'Type the email on your account. The code is sent by email (not by SMS).',
            'login.required' => 'Type the email on your account.',
        ]);
        $answer = ApiResponse::ok(['sent' => true, 'minutes' => self::MINUTES, 'resend_in' => self::RESEND_SECONDS]);

        $user = User::findForLogin($data['login']);
        if ($user === null || $user->removed_at !== null || ! filled($user->email)) {
            return $answer;
        }
        // One code each 30 seconds per account, whatever the IP.
        if (! Cache::add('shopstock:reset:sent:'.$user->id, 1, self::RESEND_SECONDS)) {
            return $answer;
        }

        $code = (string) random_int(100000, 999999);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($code), 'created_at' => now()],
        );
        Cache::forget($this->triesKey($user));
        $mail->resetCode($user, $code, self::MINUTES);
        $logger->log('auth.reset_code_sent', $user, new: ['ip' => $request->ip()], actor: $user);

        return $answer;
    }

    public function reset(Request $request, ActivityLogger $logger, MailCenter $mail): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::defaults()],
        ]);
        $wrong = ApiResponse::error('That code is wrong or has expired. Ask for a new one.', 'RESET_CODE_INVALID', 422, ['code' => ['That code is wrong or has expired.']]);

        $user = User::findForLogin($data['login']);
        if ($user === null || ! filled($user->email)) {
            Hash::check($data['code'], '$2y$12$'.str_repeat('a', 53)); // even out response time

            return $wrong;
        }
        $row = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        if ($row === null || now()->subMinutes(self::MINUTES)->greaterThan($row->created_at)) {
            return $wrong;
        }
        Cache::add($this->triesKey($user), 0, self::MINUTES * 60);
        $tries = Cache::increment($this->triesKey($user));
        if ($tries > self::MAX_TRIES) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            return $wrong;
        }
        if (! Hash::check($data['code'], $row->token)) {
            return $wrong;
        }

        DB::transaction(function () use ($user, $data) {
            $user->forceFill([
                'password' => $data['password'],
                'must_change_password' => false,
                'failed_logins' => 0,
                'locked_until' => null,
            ])->save();
            $user->tokens()->delete(); // signed out everywhere
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        });
        Cache::forget($this->triesKey($user));
        $logger->log('auth.password_reset_by_email', $user, new: ['ip' => $request->ip()], actor: $user);
        $mail->passwordChanged($user);

        return ApiResponse::ok(['reset' => true]);
    }

    private function triesKey(User $user): string
    {
        return 'shopstock:reset:tries:'.$user->id;
    }
}
