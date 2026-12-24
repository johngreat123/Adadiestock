<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountService;
use Illuminate\Console\Command;

/**
 * Developer support from the server terminal: reset any user's password
 * (including the owner's or the developer's own) when no one can log in.
 */
class ResetUserPassword extends Command
{
    protected $signature = 'shopstock:reset-password {email : The account to reset}';

    protected $description = 'Give a user a one-time temporary password, unlock the account and sign it out everywhere';

    public function handle(AccountService $accounts): int
    {
        $user = User::query()->where('email', mb_strtolower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $developer = User::query()->where('role', 'developer')->orderBy('id')->first();
        $password = $accounts->resetPassword($developer ?? $user, $user);

        $this->info("Password reset for {$user->name} ({$user->role->label()}).");
        $this->line("Temporary password: <comment>{$password}</comment>");
        $this->line('They must choose a new password when they next log in.');

        return self::SUCCESS;
    }
}
