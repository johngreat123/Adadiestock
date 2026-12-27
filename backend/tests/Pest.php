<?php

use App\Enums\Role;
use App\Models\Shop;
use App\Models\User;
use App\Support\CurrentShop;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
| Feature tests run against the MariaDB/MySQL test database (phpunit.xml),
| so row locks, CHECK constraints and triggers behave as in production.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class))
    ->in('Feature');

/**
 * Create a user with the given role and authenticate as them via Sanctum.
 */
function actingAsRole(Role $role, array $attributes = []): User
{
    $user = User::factory()->role($role)->create($attributes);
    // A shop person works in their own shop (one is made unless given).
    if ($role !== Role::Developer && ! array_key_exists('shop_id', $attributes)) {
        $shop = Shop::query()->create(['name' => 'Test shop '.$user->id, 'owner_id' => $user->id]);
        $user->forceFill(['shop_id' => $shop->id])->save();
    }
    $user = $user->fresh();
    CurrentShop::set($role === Role::Developer ? null : (int) ($user->shop_id ?? 0));
    Sanctum::actingAs($user);

    return $user;
}

/**
 * Assert the standard error envelope with the given code.
 */
function expectApiError(TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', $code)
        ->assertJsonStructure(['success', 'message', 'code', 'errors']);
}
