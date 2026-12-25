<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\InviteToken;

it('hides who shared the link and refuses changed codes', function () {
    $token = InviteToken::make(42);
    expect($token)->toHaveLength(48)->not->toContain('42')
        ->and(InviteToken::read($token))->toBe(42)
        ->and(InviteToken::make(42))->not->toBe($token); // a fresh code each time
    $bad = substr($token, 0, 10).($token[10] === 'A' ? 'B' : 'A').substr($token, 11);
    expect(InviteToken::read($bad))->toBeNull()
        ->and(InviteToken::read('not-a-code'))->toBeNull();
});

it('gives each person an encrypted link and counts shares and opens', function () {
    $seller = actingAsRole(Role::Seller);
    $path = $this->getJson('/api/v1/invite')->assertOk()->json('data.path');
    expect($path)->toStartWith('/join/')->and(InviteToken::read(substr($path, 6)))->toBe($seller->id);
    $this->postJson('/api/v1/invite/shared', ['via' => 'whatsapp'])->assertOk()->assertJsonPath('data.shared', 1);

    $code = substr($path, 6);
    $this->postJson('/api/v1/invite/open', ['code' => $code])->assertOk();
    $this->postJson('/api/v1/invite/open', ['code' => $code])->assertOk(); // same network, same day: once
    $this->postJson('/api/v1/invite/open', ['code' => 'forged'])->assertOk()->assertJsonPath('data.ok', false);
    expect($seller->fresh()->invite_opens)->toBe(1);
});

it('records who brought a new sign-up', function () {
    $owner = User::factory()->seller()->create()->fresh();
    $code = InviteToken::make($owner->id);
    $this->postJson('/api/v1/setup', [
        'name' => 'Kofi Boateng', 'email' => 'kofi@shop.test', 'phone' => '0241234567',
        'password' => 'Strong#Pass2026', 'password_confirmation' => 'Strong#Pass2026', 'invite' => $code,
    ])->assertStatus(202);
    expect(User::query()->where('email', 'kofi@shop.test')->value('referred_by'))->toBe($owner->id);

    $this->postJson('/api/v1/setup', [
        'name' => 'Ama Owusu', 'email' => 'ama2@shop.test', 'phone' => '0241234568',
        'password' => 'Strong#Pass2026', 'password_confirmation' => 'Strong#Pass2026', 'invite' => 'forged',
    ])->assertStatus(202);
    expect(User::query()->where('email', 'ama2@shop.test')->value('referred_by'))->toBeNull();
});
