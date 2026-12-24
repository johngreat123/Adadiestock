<?php

use App\Enums\Role;
use App\Models\User;

beforeEach(function () {
    $this->dev = User::factory()->create(['role' => Role::Developer]);
    $this->dev->syncRoles([Role::Developer->value]);
    $this->owner = User::factory()->create(['role' => Role::Seller, 'email' => 'ama@example.com']);
    $this->owner->syncRoles([Role::Seller->value]);
});

it('lets the developer add a user with a temporary password', function () {
    $r = $this->actingAs($this->dev)->postJson('/api/v1/users', ['name' => 'Kofi Boateng', 'email' => 'Kofi@Example.com'])
        ->assertCreated()->assertJsonPath('data.user.email', 'kofi@example.com');

    $kofi = User::query()->where('email', 'kofi@example.com')->sole();
    expect($kofi->role)->toBe(Role::Seller)->and($kofi->must_change_password)->toBeTrue()
        ->and(Hash::check($r->json('data.temporary_password'), $kofi->password))->toBeTrue();

    expectApiError($this->postJson('/api/v1/users', ['name' => 'Again', 'email' => 'kofi@example.com']), 422, 'VALIDATION_FAILED');
});

it('removes a user but keeps their history, and frees the email', function () {
    $this->actingAs($this->dev)->deleteJson("/api/v1/users/{$this->owner->id}")->assertOk();

    $this->owner->refresh();
    expect($this->owner->removed_at)->not->toBeNull()->and($this->owner->is_active)->toBeFalse()
        ->and($this->owner->email)->not->toBe('ama@example.com');
    $this->getJson('/api/v1/users')->assertOk()->assertJsonCount(0, 'data');
    expectApiError($this->deleteJson("/api/v1/users/{$this->owner->id}"), 403, 'FORBIDDEN');
    $this->postJson('/api/v1/users', ['name' => 'Ama', 'email' => 'ama@example.com'])->assertCreated();
});

it('blocks and unblocks a user', function () {
    $this->actingAs($this->dev)->postJson("/api/v1/users/{$this->owner->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
    $this->postJson("/api/v1/users/{$this->owner->id}/activate")->assertOk()->assertJsonPath('data.is_active', true);
});

it('does not let the owner manage users', function () {
    $this->actingAs($this->owner);
    expectApiError($this->postJson('/api/v1/users', ['name' => 'X', 'email' => 'x@example.com']), 403, 'FORBIDDEN');
    expectApiError($this->deleteJson("/api/v1/users/{$this->dev->id}"), 403, 'FORBIDDEN');
});
