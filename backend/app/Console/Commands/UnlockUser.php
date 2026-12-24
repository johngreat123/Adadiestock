<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountService;
use Illuminate\Console\Command;

/**
 * Developer support from the server terminal: clear a login lockout.
 */
class UnlockUser extends Command
{
    protected $signature = 'shopstock:unlock {email : The account to unlock}';

    protected $description = 'Clear failed login attempts and lockout for a user';

    public function handle(AccountService $accounts): int
    {
        $user = User::query()->where('email', mb_strtolower((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $developer = User::query()->where('role', 'developer')->orderBy('id')->first();
        $accounts->unlock($developer ?? $user, $user);
        $this->info("{$user->name} can log in again.");

        return self::SUCCESS;
    }
}
