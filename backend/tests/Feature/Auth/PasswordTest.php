<?php

use App\Enums\Role;
use App\Models\User;
use Database\Factories\UserFactory;

it('blocks everything except me, logout and change-password while a password change is required', function () {
    actingAsRole(Role::Seller, ['must_change_password' => true]);

    $this->getJson('/api/v1/auth/me')->assertOk();
    expectApiError($this->getJson('/api/v1/users'), 403, 'PASSWORD_CHANGE_REQUIRED');
});

it('changes the password and lifts the restriction', function () {
    $user = actingAsRole(Role::Seller, ['must_change_password' => true]);

    $this->postJson('/api/v1/auth/change-password', [
        'current_password' => UserFactory::PASSWORD,
        'password' => 'NewPass#2026',
        'password_confirmation' => 'NewPass#2026',
    ])->assertOk()->assertJsonPath('data.must_change_password', false);

    expect(Hash::check('NewPass#2026', $user->fresh()->password))->toBeTrue();
    $this->getJson('/api/v1/products')->assertOk();
});

it('rejects a wrong current password', function () {
    actingAsRole(Role::Seller);

    $this->postJson('/api/v1/auth/change-password', [
        'current_password' => 'Wrong#123',
        'password' => 'NewPass#2026',
        'password_confirmation' => 'NewPass#2026',
    ])->assertStatus(422)->assertJsonValidationErrors('current_password');
});

it('enforces the password policy', function (string $weak) {
    actingAsRole(Role::Seller);

    $this->postJson('/api/v1/auth/change-password', [
        'current_password' => UserFactory::PASSWORD,
        'password' => $weak,
        'password_confirmation' => $weak,
    ])->assertStatus(422)->assertJsonValidationErrors('password');
})->with(['short' => 'Ab1', 'no digits' => 'Password', 'no capitals' => 'password1']);

it('signs out other devices when the password changes', function () {
    $user = User::factory()->seller()->create(['email' => 'ama@shop.test']);
    $other = $user->createToken('phone')->plainTextToken;
    $current = $user->createToken('tablet')->plainTextToken;

    $this->withToken($current)->postJson('/api/v1/auth/change-password', [
        'current_password' => UserFactory::PASSWORD,
        'password' => 'NewPass#2026',
        'password_confirmation' => 'NewPass#2026',
    ])->assertOk();

    expect($user->tokens()->pluck('name')->all())->toBe(['tablet']);
    $this->app['auth']->forgetGuards();
    $this->withToken($other)->getJson('/api/v1/auth/me')->assertUnauthorized();
});
