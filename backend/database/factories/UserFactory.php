<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public const PASSWORD = 'Secret#123';

    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'role' => Role::Seller,
            'is_active' => true,
            'must_change_password' => false,
            'failed_logins' => 0,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Sets the role column and attaches the matching spatie role.
     */
    public function role(Role $role): static
    {
        return $this->state(fn () => ['role' => $role])
            ->afterCreating(fn (User $user) => $user->syncRoles([$role->value]));
    }

    public function developer(): static
    {
        return $this->role(Role::Developer);
    }

    public function seller(): static
    {
        return $this->role(Role::Seller);
    }
}
