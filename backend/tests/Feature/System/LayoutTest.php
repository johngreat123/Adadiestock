<?php

use App\Enums\Role;

it('gives everyone the default look until the developer changes it', function () {
    actingAsRole(Role::Seller);
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.layout.product_view', 'grid')
        ->assertJsonPath('data.layout.font', 'inter');
});

it('lets the developer set the look for the whole shop', function () {
    $look = ['product_view' => 'list', 'corners' => 'soft', 'card_style' => 'outline', 'font' => 'rounded', 'text_size' => 'large'];
    $seller = actingAsRole(Role::Seller);

    actingAsRole(Role::Developer);
    $this->getJson('/api/v1/system/layout')->assertOk()->assertJsonPath('data.options.font', ['inter', 'system', 'rounded', 'serif']);
    $this->putJson('/api/v1/system/layout', $look)->assertOk()->assertJsonPath('data.layout', $look);

    $this->actingAs($seller)->getJson('/api/v1/auth/me')->assertJsonPath('data.layout', $look);
    expect(\App\Models\AppNotification::query()->where('type', 'layout.changed')->exists())->toBeTrue();
});

it('refuses unknown values and keeps shop managers out', function () {
    actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/layout', ['product_view' => 'carousel', 'corners' => 'soft', 'card_style' => 'flat', 'font' => 'comic', 'text_size' => 'huge'])
        ->assertStatus(422)->assertJsonValidationErrors(['product_view', 'font', 'text_size']);

    actingAsRole(Role::Seller);
    $this->getJson('/api/v1/system/layout')->assertForbidden();
    $this->putJson('/api/v1/system/layout', ['product_view' => 'list', 'corners' => 'soft', 'card_style' => 'flat', 'font' => 'inter', 'text_size' => 'normal'])->assertForbidden();
});
