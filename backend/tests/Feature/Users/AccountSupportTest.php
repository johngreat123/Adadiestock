<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Factories\UserFactory;

it('lets the developer reset the owner password', function () {
    $owner = User::factory()->seller()->create();
    $owner->createToken('phone');
    $developer = actingAsRole(Role::Developer);

    $response = $this->postJson("/api/v1/users/{$owner->id}/reset-password")->assertOk();

    $temporary = $response->json('data.temporary_password');
    $owner->refresh();
    expect($temporary)->toMatch('/[A-Z]/')->toMatch('/[a-z]/')->toMatch('/\d/')
        ->and(Hash::check($temporary, $owner->password))->toBeTrue()
        ->and($owner->must_change_password)->toBeTrue()
        ->and($owner->tokens()->count())->toBe(0);

    $log = ActivityLog::query()->where('action', 'user.password_reset')->sole();
    expect($log->user_id)->toBe($developer->id)
        ->and($log->subject_id)->toBe($owner->id)
        ->and(json_encode($log->getAttributes()))->not->toContain($temporary);
});

it('does not let the owner manage any account, including the developer', function () {
    $owner = actingAsRole(Role::Seller);
    $developer = User::factory()->developer()->create();
    $otherOwner = User::factory()->seller()->create();

    expectApiError($this->getJson('/api/v1/users'), 403, 'FORBIDDEN');
    foreach ([$developer, $owner, $otherOwner] as $target) {
        expectApiError($this->postJson("/api/v1/users/{$target->id}/reset-password"), 403, 'FORBIDDEN');
    }
});

it('lets the developer unlock the owner', function () {
    $owner = User::factory()->seller()->create(['locked_until' => now()->addMinutes(10), 'failed_logins' => 3]);
    actingAsRole(Role::Developer);

    $this->postJson("/api/v1/users/{$owner->id}/unlock")->assertOk()->assertJsonPath('data.is_locked', false);
    expect($owner->fresh()->failed_logins)->toBe(0);
});

it('deactivates an account, signs it out, and reactivates it', function () {
    $owner = User::factory()->seller()->create(['email' => 'ama@shop.test']);
    $owner->createToken('phone');
    actingAsRole(Role::Developer);

    $this->postJson("/api/v1/users/{$owner->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
    expect($owner->tokens()->count())->toBe(0);

    $this->postJson("/api/v1/users/{$owner->id}/activate")->assertOk()->assertJsonPath('data.is_active', true);
});

it('lists the owner account for the developer', function () {
    User::factory()->seller()->create();
    actingAsRole(Role::Developer);

    expect(collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('role')->all())->toBe(['seller']);
});

it('resets a password from the terminal', function () {
    User::factory()->developer()->create();
    $owner = User::factory()->seller()->create(['email' => 'ama@shop.test']);

    $this->artisan('shopstock:reset-password', ['email' => 'ama@shop.test'])
        ->expectsOutputToContain('Temporary password')
        ->assertSuccessful();

    expect($owner->fresh()->must_change_password)->toBeTrue()
        ->and(Hash::check(UserFactory::PASSWORD, $owner->fresh()->password))->toBeFalse();
});
