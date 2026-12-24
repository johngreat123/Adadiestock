<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data. Demo accounts all use the password "Shop@2026" and must not
 * exist in production (see README).
 */
class DatabaseSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Shop@2026';

    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        foreach (Setting::DEFAULTS as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->user('John Seglah', 'dev@shopstock.test', Role::Developer);
        $this->user('Ama Mensah', 'ama@shopstock.test', Role::Seller, '+233 24 000 0001');
        // The owner sells herself: no cashier or other logins (2026-12-24).

        $this->call(DemoShopSeeder::class);
    }

    private function user(string $name, string $email, Role $role, ?string $phone = null): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->fill(['name' => $name, 'phone' => $phone, 'password' => self::DEMO_PASSWORD]);
        $user->assignAppRole($role);

        return $user;
    }
}
