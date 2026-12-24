<?php

use App\Enums\Role;

it('lets the developer switch off processes and hide tabs for the shop manager', function () {
    $owner = actingAsRole(Role::Seller);
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.hidden_tabs', []);
    expect($owner->can('sales.return'))->toBeTrue();

    actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/access', ['blocked' => ['sales.return', 'prices.change'], 'hidden_tabs' => ['stock']])
        ->assertOk()->assertJsonPath('data.blocked', ['sales.return', 'prices.change']);

    // Enforced on the server, not just hidden.
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $owner = $owner->fresh();
    expect($owner->can('sales.return'))->toBeFalse()->and($owner->can('prices.change'))->toBeFalse()
        ->and($owner->can('sales.create'))->toBeTrue();
    $this->actingAs($owner)->getJson('/api/v1/auth/me')
        ->assertJsonPath('data.hidden_tabs', ['stock'])
        ->assertJsonMissing(['sales.return']);

    // Switching back on restores it.
    actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/access', ['blocked' => [], 'hidden_tabs' => []])->assertOk();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    expect($owner->fresh()->can('sales.return'))->toBeTrue();
});

it('never lets the shop manager get developer powers or change access', function () {
    actingAsRole(Role::Developer);
    expectApiError($this->putJson('/api/v1/system/access', ['blocked' => ['users.manage'], 'hidden_tabs' => ['more']]), 422, 'VALIDATION_FAILED');

    actingAsRole(Role::Seller);
    expectApiError($this->getJson('/api/v1/system/access'), 403, 'FORBIDDEN');
    expectApiError($this->putJson('/api/v1/system/access', ['blocked' => [], 'hidden_tabs' => []]), 403, 'FORBIDDEN');
});
