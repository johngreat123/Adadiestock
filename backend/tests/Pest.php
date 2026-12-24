<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    $user = User::factory()->role($role)->create($attributes)->fresh();
    Sanctum::actingAs($user);

    return $user;
}

/**
 * Assert the standard error envelope with the given code.
 */
function expectApiError(\Illuminate\Testing\TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', $code)
        ->assertJsonStructure(['success', 'message', 'code', 'errors']);
}
