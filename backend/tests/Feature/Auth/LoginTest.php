<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Factories\UserFactory;

function login(string $email, string $password = UserFactory::PASSWORD): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password, 'device_name' => 'pest']);
}

it('logs in and returns a token, role and permissions', function () {
    $user = User::factory()->seller()->create(['email' => 'ama@shop.test']);

    $response = login('AMA@shop.test ')->assertOk();

    $response->assertJsonPath('success', true)
        ->assertJsonPath('data.user.role', 'seller')
        ->assertJsonPath('data.user.email', 'ama@shop.test');
    expect($response->json('data.token'))->toBeString()->not->toBeEmpty()
        ->and($response->json('data.expires_at'))->not->toBeNull()
        ->and($response->json('data.user.permissions'))->toContain('products.manage', 'cost.view')
        ->and($user->fresh()->last_login_at)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', 'auth.login')->count())->toBe(1);
});

it('gives the same error for an unknown email and a wrong password', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test']);

    expectApiError(login('nobody@shop.test'), 401, 'INVALID_CREDENTIALS');
    expectApiError(login('ama@shop.test', 'Wrong#123'), 401, 'INVALID_CREDENTIALS');
});

it('locks the account after five wrong passwords, even for the right password', function () {
    $user = User::factory()->seller()->create(['email' => 'ama@shop.test']);

    foreach (range(1, 5) as $_) {
        login('ama@shop.test', 'Wrong#123');
    }

    expect($user->fresh()->isLocked())->toBeTrue();
    expectApiError(login('ama@shop.test'), 423, 'ACCOUNT_LOCKED');
    expect(ActivityLog::query()->where('action', 'auth.locked')->exists())->toBeTrue();
});

it('lets the user in again after the lockout expires', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test', 'locked_until' => now()->addMinutes(15)]);

    $this->travel(16)->minutes();

    login('ama@shop.test')->assertOk();
});

it('refuses a deactivated account', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test', 'is_active' => false, 'last_login_at' => now()->subDay()]);

    expectApiError(login('ama@shop.test'), 403, 'ACCOUNT_DISABLED');
});

it('validates the login request', function () {
    $response = $this->postJson('/api/v1/auth/login', ['login' => '']);

    expectApiError($response, 422, 'VALIDATION_FAILED');
    $response->assertJsonValidationErrors(['login', 'password']);
});

it('rate-limits repeated login attempts', function () {
    foreach (range(1, 10) as $_) {
        login('nobody@shop.test');
    }

    expectApiError(login('nobody@shop.test'), 429, 'TOO_MANY_REQUESTS');
});

it('revokes the token on logout', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test']);
    $token = login('ama@shop.test')->json('data.token');

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

    $this->app['auth']->forgetGuards();
    expectApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 401, 'UNAUTHENTICATED');
});

it('rejects an expired token', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test']);
    $token = login('ama@shop.test')->json('data.token');

    $this->travel(config('sanctum.expiration') + 1)->minutes();

    expectApiError($this->withToken($token)->getJson('/api/v1/auth/me'), 401, 'UNAUTHENTICATED');
});

it('returns the signed-in user from me', function () {
    actingAsRole(Role::Seller, ['name' => 'Ama']);

    $this->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.name', 'Ama')
        ->assertJsonPath('data.role', 'seller')
        ->assertJsonMissingPath('data.password');
});

it('uses the error envelope for unknown routes and missing auth', function () {
    expectApiError($this->getJson('/api/v1/does-not-exist'), 404, 'NOT_FOUND');
    expectApiError($this->getJson('/api/v1/auth/me'), 401, 'UNAUTHENTICATED');
});

it('reports health', function () {
    $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('data.database', true);
});
