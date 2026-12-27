<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Login with account lockout, logout and self-service password change.
 */
class AuthService
{
    public const MAX_FAILED_LOGINS = 5;

    public const LOCKOUT_MINUTES = 15;

    public function __construct(private readonly ActivityLogger $logger, private readonly Firewall $firewall) {}

    /**
     * @return array{user: User, token: string, expires_at: string|null}
     */
    public function login(string $login, string $password, string $deviceName): array
    {
        $user = $this->verifyCredentials($login, $password);

        $user->forceFill(['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();

        $minutes = config('sanctum.expiration');
        $expiresAt = $minutes ? now()->addMinutes((int) $minutes) : null;
        $token = $user->createToken(mb_substr($deviceName, 0, 100), ['*'], $expiresAt);

        $this->logger->log('auth.login', $user, actor: $user);
        app(MailCenter::class)->loginAlert($user, $deviceName, request()->ip());

        return ['user' => $user, 'token' => $token->plainTextToken, 'expires_at' => $expiresAt?->toIso8601String()];
    }

    /**
     * Password check shared by the app and the Console: lockout, failed-try
     * counting, pending and disabled accounts. Returns the account when the
     * password is right and the account may sign in.
     */
    public function verifyCredentials(string $login, string $password): User
    {
        $user = User::findForLogin($login); // email or phone number

        if ($user === null) {
            Hash::check($password, '$2y$12$'.str_repeat('a', 53)); // even out response time
            $this->firewall->recordLoginFailure((string) request()->ip());
            // Recorded (with the login masked) so support can see guessing from one network.
            $this->logger->log('auth.login_failed', new: ['reason' => 'unknown account', 'login' => self::maskLogin($login)]);
            throw $this->invalidCredentials();
        }

        if ($user->isLocked()) {
            throw new BusinessRuleException(
                'Too many failed attempts. Try again in '.$this->minutesLeft($user).' minute(s) or contact support.',
                'ACCOUNT_LOCKED',
                423,
            );
        }

        if (! Hash::check($password, $user->password)) {
            $this->recordFailure($user);
            $this->firewall->recordLoginFailure((string) request()->ip());
            throw $this->invalidCredentials();
        }

        if ($user->isPending()) {
            // Signed up when sign-ups still waited for approval: they no longer wait.
            $user->forceFill(['is_active' => true])->save();
            $this->logger->log('user.activated', $user, new: ['reason' => 'sign-up no longer needs approval'], actor: $user);
            app(Notifier::class)->resolvePending($user);
        }

        $user->liftExpiredBlock();
        if (! $user->is_active) {
            $this->logger->log('auth.login_blocked', $user, actor: $user, new: ['reason' => 'inactive']);
            $why = ($user->block_reason ?? null) ? ' Reason: '.$user->block_reason.'.' : '';
            $until = ($user->blocked_until ?? null) ? ' It opens again on '.$user->blocked_until->timezone(config('app.timezone'))->format('j M Y \a\t H:i').'.' : '';
            throw new BusinessRuleException(($until ? 'This account is blocked for now.' : 'This account has been disabled.').$why.$until.' Please contact support.', 'ACCOUNT_DISABLED', 403);
        }
        if ($user->removed_at !== null) {
            throw $this->invalidCredentials();
        }

        return $user;
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
        $this->logger->log('auth.logout', $user, actor: $user);
    }

    public function changePassword(User $user, string $current, string $new): void
    {
        if (! Hash::check($current, $user->password)) {
            throw new BusinessRuleException('Your current password is not correct.', 'VALIDATION_FAILED', 422, [
                'current_password' => ['Your current password is not correct.'],
            ]);
        }
        if (Hash::check($new, $user->password)) {
            throw new BusinessRuleException('Choose a password different from the current one.', 'VALIDATION_FAILED', 422, [
                'password' => ['Choose a password different from the current one.'],
            ]);
        }

        $user->forceFill(['password' => $new, 'must_change_password' => false])->save();

        // Sign out every other device; keep the one making this request.
        $currentId = $user->currentAccessToken()?->getKey();
        $user->tokens()->when($currentId, fn ($q) => $q->whereKeyNot($currentId))->delete();

        $this->logger->log('auth.password_changed', $user, actor: $user);
        app(MailCenter::class)->passwordChanged($user);
    }

    /** A wrong password or a wrong Console code: counts towards the lockout. */
    public function recordFailure(User $user): void
    {
        $failures = $user->failed_logins + 1;

        if ($failures >= self::MAX_FAILED_LOGINS) {
            $user->forceFill(['failed_logins' => 0, 'locked_until' => now()->addMinutes(self::LOCKOUT_MINUTES)])->save();
            app(Notifier::class)->send('security.locked', "{$user->name}'s account was locked", 'Too many wrong passwords. It unlocks by itself in '.self::LOCKOUT_MINUTES.' minutes, or unlock it in Support.', '/support', [Role::Developer]);
            $this->logger->log('auth.locked', $user, actor: $user, new: ['minutes' => self::LOCKOUT_MINUTES]);

            return;
        }

        $user->forceFill(['failed_logins' => $failures])->save();
        $this->logger->log('auth.login_failed', $user, actor: $user, new: ['attempt' => $failures]);
    }

    private function minutesLeft(User $user): int
    {
        return max(1, (int) ceil(now()->diffInSeconds($user->locked_until) / 60));
    }

    private function invalidCredentials(): BusinessRuleException
    {
        return new BusinessRuleException('Email, phone number or password is incorrect.', 'INVALID_CREDENTIALS', 401);
    }

    /** "ama@shop.com" → "am***@shop.com", "0240000001" → "024****01". */
    public static function maskLogin(string $login): string
    {
        $login = trim(mb_substr($login, 0, 120));
        if (str_contains($login, '@')) {
            [$name, $domain] = explode('@', $login, 2);

            return mb_substr($name, 0, 2).'***@'.$domain;
        }
        $len = mb_strlen($login);

        return $len <= 5 ? str_repeat('*', $len) : mb_substr($login, 0, 3).str_repeat('*', $len - 5).mb_substr($login, -2);
    }
}
