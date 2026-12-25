<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Account support actions used by the developer for the owner's account:
 * reset password, unlock, deactivate and reactivate. Authorisation is done by UserPolicy
 * before these methods are called.
 */
class AccountService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * Replace the password with a one-time temporary password, clear any
     * lockout and sign the user out everywhere. The temporary password is
     * returned once and never stored or logged in plain text.
     */
    public function resetPassword(User $actor, User $target): string
    {
        $password = self::temporaryPassword();

        DB::transaction(function () use ($actor, $target, $password) {
            $target->forceFill([
                'password' => $password,
                'must_change_password' => true,
                'failed_logins' => 0,
                'locked_until' => null,
            ])->save();
            $target->tokens()->delete();

            $this->logger->log('user.password_reset', $target, actor: $actor);
        });

        return $password;
    }

    /**
     * Add a shop user (developer only). Returns a one-time temporary
     * password; they choose their own at first sign-in.
     *
     * @param  array{name: string, email: string, phone?: string|null}  $data
     * @return array{user: User, password: string}
     */
    public function create(User $actor, array $data): array
    {
        $password = self::temporaryPassword();

        $user = DB::transaction(function () use ($actor, $data, $password) {
            $user = new User([
                'name' => $data['name'], 'email' => mb_strtolower(trim($data['email'])),
                'phone' => ($data['phone'] ?? null) ?: null, 'password' => $password,
            ]);
            $user->must_change_password = true;
            $user->assignAppRole(Role::Seller);
            $this->logger->log('user.created', $user, new: ['name' => $user->name, 'email' => $user->email], actor: $actor);

            return $user;
        });

        return ['user' => $user, 'password' => $password];
    }

    /**
     * Remove a user. Their sales, stock and activity history stay (the
     * records point at them), so the account is kept but hidden, signed out
     * for good, and its email is freed so it can be used again.
     */
    public function remove(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target) {
            $old = ['email' => $target->email, 'is_active' => $target->is_active];
            $target->forceFill([
                'email' => 'removed-'.$target->id.'-'.now()->timestamp.'@removed.invalid',
                'phone' => null,
                'is_active' => false,
                'removed_at' => now(),
                'password' => self::temporaryPassword().self::temporaryPassword(),
            ])->save();
            $target->tokens()->delete();
            $this->logger->log('user.removed', $target, old: $old, actor: $actor);
        });
    }

    public function unlock(User $actor, User $target): void
    {
        $old = ['locked_until' => $target->locked_until?->toIso8601String()];
        $target->forceFill(['failed_logins' => 0, 'locked_until' => null])->save();
        $this->logger->log('user.unlocked', $target, old: $old, actor: $actor);
    }

    public function setActive(User $actor, User $target, bool $active): void
    {
        DB::transaction(function () use ($actor, $target, $active) {
            $old = ['is_active' => $target->is_active];
            $target->forceFill($active ? ['is_active' => true, 'blocked_until' => null, 'block_reason' => null] : ['is_active' => false])->save();
            if (! $active) {
                $target->tokens()->delete();
            }
            $this->logger->log($active ? 'user.activated' : 'user.deactivated', $target, old: $old, new: ['is_active' => $active], actor: $actor);
        });
    }

    /**
     * Readable but strong: e.g. "Kofi-7Qm4-Rt82". Always satisfies the
     * password policy (upper, lower, digit, 14 characters).
     */
    public static function temporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; // no I/O to avoid confusion with 1/0
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $pick = fn (string $set, int $n) => implode('', array_map(
            fn () => $set[random_int(0, strlen($set) - 1)],
            range(1, $n),
        ));
        $chunk = fn () => $pick($upper, 1).$pick($lower, 1).random_int(10, 99);

        return $pick($upper, 1).$pick($lower, 3).'-'.$chunk().'-'.$chunk().random_int(0, 9);
    }
}
