<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Maintenance;
use Database\Factories\UserFactory;

it('closes the app for everyone during maintenance, but never for support', function () {
    $seller = actingAsRole(Role::Seller);
    Setting::put(Maintenance::KEY, ['on' => true, 'message' => 'Stock count today.', 'everyone' => true], null);

    $res = $this->getJson('/api/v1/products');
    expectApiError($res, 503, 'MAINTENANCE');
    expect($res->json('message'))->toBe('Stock count today.');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.maintenance.message', 'Stock count today.');

    actingAsRole(Role::Developer);
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.maintenance', null);
});

it('can close the app for chosen people only, and opens by itself at the end time', function () {
    $a = User::factory()->seller()->create();
    $b = User::factory()->seller()->create();
    Setting::put(Maintenance::KEY, ['on' => true, 'everyone' => false, 'user_ids' => [$a->id], 'until' => now()->addHour()->toIso8601String()], null);
    expect(Maintenance::appliesTo($a))->toBeTrue()->and(Maintenance::appliesTo($b))->toBeFalse();

    $this->travel(61)->minutes();
    expect(Maintenance::appliesTo($a))->toBeFalse();
});

it('hides tabs and switches buttons off for one person, for a while', function () {
    Setting::put('hidden_tabs', ['sales'], null);
    $seller = actingAsRole(Role::Seller);
    $seller->forceFill(['hidden_tabs' => ['stock'], 'blocked_permissions' => ['sales.create'], 'limits_until' => now()->addMinutes(30)])->save();

    $me = $this->getJson('/api/v1/auth/me')->assertOk()->json('data');
    expect($me['hidden_tabs'])->toEqualCanonicalizing(['sales', 'stock'])
        ->and($me['permissions'])->not->toContain('sales.create')
        ->and($seller->fresh()->can('sales.create'))->toBeFalse();

    $this->travel(31)->minutes();
    $fresh = $seller->fresh();
    expect($fresh->personallyHiddenTabs())->toBe([])->and($fresh->can('sales.create'))->toBeTrue();
});

it('tells a blocked person why and until when, and lets them back in after', function () {
    $seller = User::factory()->seller()->create(['phone' => '0247770001']);
    $seller->forceFill(['is_active' => false, 'last_login_at' => now()->subDay(), 'blocked_until' => now()->addHours(2), 'block_reason' => 'phone lost'])->save();

    $res = $this->postJson('/api/v1/auth/login', ['login' => $seller->email, 'password' => UserFactory::PASSWORD]);
    expectApiError($res, 403, 'ACCOUNT_DISABLED');
    expect($res->json('message'))->toContain('phone lost')->toContain('opens again');

    $this->travel(121)->minutes();
    $this->postJson('/api/v1/auth/login', ['login' => $seller->email, 'password' => UserFactory::PASSWORD])->assertOk();
    expect($seller->fresh())->is_active->toBeTrue()->blocked_until->toBeNull()->block_reason->toBeNull();
});
