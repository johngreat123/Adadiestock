<?php

namespace App\Console\Commands;

use App\Services\ShopInstaller;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * First-time production setup, instead of the demo seeders: roles and
 * permissions, default settings, the shop name, and the two real logins
 * (developer and owner), each with a one-time temporary password.
 */
class InstallShop extends Command
{
    protected $signature = 'shopstock:install
        {--shop= : Shop name shown on receipts and reports}
        {--owner-name=} {--owner-email=} {--owner-phone=}
        {--developer-name=} {--developer-email=}';

    protected $description = 'Set up a new shop: roles, settings, developer and owner logins';

    public function handle(ShopInstaller $installer): int
    {
        if ($installer->hasAccounts()) {
            $this->error('This database already has accounts. shopstock:install is only for a fresh, empty database.');
            $this->line('To give someone a new password use: php artisan shopstock:reset-password <email>');

            return self::FAILURE;
        }

        $input = [
            'shop' => $this->option('shop') ?: $this->ask('Shop name (on receipts and reports)'),
            'owner_name' => $this->option('owner-name') ?: $this->ask("Owner's full name"),
            'owner_email' => $this->option('owner-email') ?: $this->ask("Owner's email (her login)"),
            'owner_phone' => $this->option('owner-phone') ?? $this->ask("Owner's phone (optional)", ''),
            'developer_name' => $this->option('developer-name') ?: $this->ask('Your name (developer / support)'),
            'developer_email' => $this->option('developer-email') ?: $this->ask('Your email (your login)'),
        ];
        $validator = Validator::make($input, [
            'shop' => ['required', 'string', 'min:2', 'max:80'],
            'owner_name' => ['required', 'string', 'max:100'],
            'owner_email' => ['required', 'email', 'different:developer_email'],
            'owner_phone' => ['nullable', 'string', 'max:20'],
            'developer_name' => ['required', 'string', 'max:100'],
            'developer_email' => ['required', 'email'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $installer->migrate();
        $passwords = $installer->install($input);

        $this->info("{$input['shop']} is set up.");
        $this->table(['Login', 'Email', 'Temporary password'], [
            ['Developer (you)', mb_strtolower($input['developer_email']), $passwords['developer']],
            ['Owner', mb_strtolower($input['owner_email']), $passwords['owner']],
        ]);
        $this->line('Each must choose a new password at first sign-in. Give the owner hers privately (call or in person).');
        $this->line('Next: php artisan shopstock:security-check');

        return self::SUCCESS;
    }

}
