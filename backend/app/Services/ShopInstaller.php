<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * First-time setup of a real shop (never the demo seeders): database
 * tables, roles and permissions, settings, and the developer and owner
 * logins with one-time temporary passwords. Used by `shopstock:install`
 * and by the browser setup screen (for hosting without a terminal).
 */
class ShopInstaller
{
    public function databaseReachable(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function isMigrated(): bool
    {
        try {
            return Schema::hasTable('users') && Schema::hasTable('stock_movements');
        } catch (Throwable) {
            return false;
        }
    }

    public function hasAccounts(): bool
    {
        return $this->isMigrated() && User::query()->exists();
    }

    /** The owner has registered (the sign-up screen is closed for good). */
    public function hasOwner(): bool
    {
        return $this->isMigrated() && User::query()->where('role', Role::Seller->value)->exists();
    }

    /**
     * Owner sign-up from the browser: creates the tables if needed, roles,
     * settings, the built-in developer login (from .env) and the owner with
     * the password she chose. Refused once an owner exists.
     *
     * @param  array{shop: string, name: string, email: string, phone?: string|null, password: string}  $data
     */
    public function registerOwner(array $data): User
    {
        if (! $this->isMigrated()) {
            $this->migrate();
        }

        return DB::transaction(function () use ($data) {
            if (User::query()->where('role', Role::Seller->value)->lockForUpdate()->exists()) {
                throw new LogicException('This shop already has an owner.');
            }
            (new RolesAndPermissionsSeeder)->run();
            foreach (Setting::DEFAULTS as $key => $value) {
                Setting::put($key, $key === 'business_name' ? $data['shop'] : (Setting::get($key) ?? $value), null);
            }
            $this->ensureDeveloper();

            $owner = new User([
                'name' => $data['name'], 'email' => mb_strtolower(trim($data['email'])),
                'phone' => ($data['phone'] ?? null) ?: null, 'password' => $data['password'],
            ]);
            $owner->must_change_password = false;
            $owner->assignAppRole(Role::Seller);
            self::giveShop($owner, $data['shop']);

            return $owner;
        });
    }

    /**
     * A later sign-up: a shop user with their own password and their own
     * shop, who can sign in at once. Nobody else's shop or stock is visible
     * to them; the developer can still block them or hide the shop.
     *
     * @param  array{name: string, email: string, phone?: string|null, password: string, shop?: string|null}  $data
     */
    public function registerSeller(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'], 'email' => mb_strtolower(trim($data['email'])),
                'phone' => ($data['phone'] ?? null) ?: null, 'password' => $data['password'],
            ]);
            $user->is_active = true;
            $user->must_change_password = false;
            $user->assignAppRole(Role::Seller);
            // Older app versions sign up without a shop name: they are asked after signing in.
            if (filled($data['shop'] ?? null)) {
                self::giveShop($user, (string) $data['shop']);
            }

            return $user;
        });
    }

    /** Creates the built-in developer login from .env if it is set and missing. */
    public function ensureDeveloper(): ?User
    {
        $email = mb_strtolower(trim((string) config('shopstock.developer.email')));
        $password = (string) config('shopstock.developer.password');
        if ($email === '' || $password === '' || User::query()->where('email', $email)->exists()) {
            return null;
        }
        $dev = new User(['name' => (string) config('shopstock.developer.name'), 'email' => $email, 'password' => $password]);
        // The .env password only opens the door once: a new one is chosen at first sign-in.
        $dev->must_change_password = true;
        $dev->assignAppRole(Role::Developer);

        return $dev;
    }

    public function migrate(): string
    {
        Artisan::call('migrate', ['--force' => true]);

        return Artisan::output();
    }

    /**
     * @param  array{shop: string, owner_name: string, owner_email: string, owner_phone?: string|null, developer_name: string, developer_email: string}  $data
     * @return array{developer: string, owner: string} temporary passwords (shown once)
     */
    public function install(array $data): array
    {
        if ($this->hasAccounts()) {
            throw new RuntimeException('This shop is already set up.');
        }

        return DB::transaction(function () use ($data) {
            (new RolesAndPermissionsSeeder)->run();
            foreach (Setting::DEFAULTS as $key => $value) {
                Setting::put($key, $key === 'business_name' ? $data['shop'] : $value, null);
            }

            $owner = $this->account($data['owner_name'], $data['owner_email'], $data['owner_phone'] ?? null, Role::Seller);
            self::giveShop(User::query()->where('email', mb_strtolower(trim($data['owner_email'])))->firstOrFail(), $data['shop']);

            return [
                'developer' => $this->account($data['developer_name'], $data['developer_email'], null, Role::Developer),
                'owner' => $owner,
            ];
        });
    }

    /**
     * Server checks shown on the setup screen.
     *
     * @return list<array{label: string, ok: bool}>
     */
    public function requirements(): array
    {
        $writable = fn (string $p) => is_dir($p) && is_writable($p);

        return [
            ['label' => 'PHP 8.3 or newer (this server: '.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, '8.3.0', '>=')],
            ...array_map(fn ($ext) => ['label' => "PHP extension: {$ext}", 'ok' => extension_loaded($ext)],
                ['pdo_mysql', 'mbstring', 'bcmath', 'gd', 'zip', 'sodium', 'openssl', 'fileinfo']),
            ['label' => 'storage/ folder is writable', 'ok' => $writable(storage_path()) && $writable(storage_path('framework'))],
            ['label' => 'bootstrap/cache folder is writable', 'ok' => $writable(base_path('bootstrap/cache'))],
            ['label' => 'Database connection works', 'ok' => $this->databaseReachable()],
        ];
    }

    /** A new person's own shop (no audit entry: the sign-up itself is logged). */
    public static function giveShop(User $user, string $name): Shop
    {
        $shop = Shop::query()->create(['name' => mb_substr(trim($name), 0, 80), 'owner_id' => $user->id]);
        $user->forceFill(['shop_id' => $shop->id])->save();

        return $shop;
    }

    private function account(string $name, string $email, ?string $phone, Role $role): string
    {
        $password = AccountService::temporaryPassword();
        $user = new User(['name' => $name, 'email' => mb_strtolower(trim($email)), 'phone' => $phone ?: null, 'password' => $password]);
        $user->must_change_password = true;
        $user->assignAppRole($role);

        return $password;
    }
}
