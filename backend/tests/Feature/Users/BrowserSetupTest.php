<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;

function signupPayload(array $overrides = []): array
{
    $email = $overrides['email'] ?? 'Ama@Example.com';

    return array_merge([
        'shop' => 'Plug Shop', 'name' => 'Ama Mensah', 'email' => $email,
        'phone' => '024'.str_pad((string) (crc32(strtolower($email)) % 10_000_000), 7, '0', STR_PAD_LEFT),
        'password' => 'Kente-Market-77', 'password_confirmation' => 'Kente-Market-77',
    ], $overrides);
}

beforeEach(function () {
    config(['shopstock.developer' => ['name' => 'ShopStock Support', 'email' => 'developer@plug.test', 'password' => 'Dev-Secret-2026!']]);
});

it('lets the owner register herself and builds in the developer login', function () {
    $this->getJson('/api/v1/setup')->assertOk()->assertJsonPath('data.open', true);

    $r = $this->postJson('/api/v1/setup', signupPayload())->assertCreated()
        ->assertJsonPath('data.user.email', 'ama@example.com');

    $owner = User::query()->where('email', 'ama@example.com')->sole();
    expect($owner->role)->toBe(Role::Seller)
        ->and($owner->must_change_password)->toBeFalse()
        ->and(Hash::check('Kente-Market-77', $owner->password))->toBeTrue()
        ->and(Setting::get('business_name'))->toBe('Plug Shop');

    $dev = User::query()->where('email', 'developer@plug.test')->sole();
    expect($dev->must_change_password)->toBeTrue(); // the .env password works once
    expect($dev->role)->toBe(Role::Developer)->and(Hash::check('Dev-Secret-2026!', $dev->password))->toBeTrue();

    // Signed in straight away with the returned token.
    $this->withToken($r->json('data.token'))->getJson('/api/v1/products')->assertOk();
    // The developer signs in with the built-in login.
    $this->postJson('/api/v1/auth/login', ['email' => 'developer@plug.test', 'password' => 'Dev-Secret-2026!'])->assertOk();
});

it('makes later sign-ups wait for the developer to approve them', function () {
    $this->postJson('/api/v1/setup', signupPayload())->assertCreated();
    $this->getJson('/api/v1/setup')->assertJsonPath('data.first', false)->assertJsonPath('data.requirements', []);

    // Cannot rename the shop or take an existing email.
    $this->postJson('/api/v1/setup', signupPayload(['shop' => 'Hijack', 'name' => 'Kofi', 'email' => 'kofi@example.com']))
        ->assertStatus(202)->assertJsonPath('data.pending', true)->assertJsonMissingPath('data.token');
    expect(Setting::get('business_name'))->toBe('Plug Shop');
    // Same answer for a used email (nobody can probe who has an account), and nothing is created.
    $this->postJson('/api/v1/setup', signupPayload(['email' => 'kofi@example.com', 'name' => 'Imposter']))->assertStatus(202);
    expect(User::query()->where('email', 'kofi@example.com')->sole()->name)->toBe('Kofi');

    $kofi = User::query()->where('email', 'kofi@example.com')->sole();
    expect($kofi->is_active)->toBeFalse()->and($kofi->isPending())->toBeTrue();
    expectApiError($this->postJson('/api/v1/auth/login', ['email' => 'kofi@example.com', 'password' => 'Kente-Market-77']), 403, 'ACCOUNT_PENDING');

    // The developer approves; Kofi signs in with his own password.
    $dev = User::query()->where('email', 'developer@plug.test')->sole();
    $dev->forceFill(['must_change_password' => false])->save(); // after choosing their own password
    $this->actingAs($dev)->postJson("/api/v1/users/{$kofi->id}/activate")->assertOk()->assertJsonPath('data.is_pending', false);
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => 'kofi@example.com', 'password' => 'Kente-Market-77'])->assertOk();
});

it('checks the password and refuses the developer email', function () {
    expectApiError($this->postJson('/api/v1/setup', signupPayload(['password_confirmation' => 'other'])), 422, 'VALIDATION_FAILED');
    expectApiError($this->postJson('/api/v1/setup', signupPayload(['password' => 'short', 'password_confirmation' => 'short'])), 422, 'VALIDATION_FAILED');
    expectApiError($this->postJson('/api/v1/setup', signupPayload(['email' => 'Developer@plug.test'])), 422, 'VALIDATION_FAILED');
    expect(User::query()->count())->toBe(0);
});

it('works without a developer login configured', function () {
    config(['shopstock.developer.email' => null]);

    $this->postJson('/api/v1/setup', signupPayload())->assertCreated();
    expect(User::query()->count())->toBe(1);
});

it('silently drops bot sign-ups that fill the hidden field', function () {
    $this->postJson('/api/v1/setup', signupPayload())->assertCreated();
    $this->postJson('/api/v1/setup', signupPayload(['email' => 'bot@example.com', 'website' => 'http://spam']))->assertStatus(202);
    expect(User::query()->where('email', 'bot@example.com')->exists())->toBeFalse();
});

it('caps how many sign-ups can wait for approval', function () {
    config(['shopstock.signup.max_pending' => 2]);
    $this->postJson('/api/v1/setup', signupPayload())->assertCreated();
    $this->postJson('/api/v1/setup', signupPayload(['email' => 'a@example.com']))->assertStatus(202);
    $this->postJson('/api/v1/setup', signupPayload(['email' => 'b@example.com']))->assertStatus(202);
    expectApiError($this->postJson('/api/v1/setup', signupPayload(['email' => 'c@example.com'])), 429, 'SIGNUP_FULL');
});

it('limits sign-up attempts from one address', function () {
    $this->postJson('/api/v1/setup', signupPayload())->assertCreated();
    foreach (range(1, 4) as $i) {
        $this->postJson('/api/v1/setup', signupPayload(['email' => "p{$i}@example.com"]))->assertStatus(202);
    }
    $this->postJson('/api/v1/setup', signupPayload(['email' => 'p9@example.com']))->assertStatus(429);
});

it('asks for a valid phone number at sign-up', function () {
    $this->postJson('/api/v1/setup', signupPayload(['phone' => '']))->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->postJson('/api/v1/setup', signupPayload(['phone' => '12']))->assertStatus(422)->assertJsonValidationErrors('phone');
});

it('lets the new owner sign in with the phone number from sign-up', function () {
    $this->postJson('/api/v1/setup', signupPayload(['phone' => '+233 20 555 1234']))->assertCreated();

    $this->postJson('/api/v1/auth/login', ['login' => '020 555 1234', 'password' => 'Kente-Market-77'])->assertOk();
});

it('gives a used phone number the same answer without creating anything', function () {
    $this->postJson('/api/v1/setup', signupPayload(['phone' => '0205551234']))->assertCreated();
    $before = \App\Models\User::count();

    $this->postJson('/api/v1/setup', signupPayload(['email' => 'new@example.com', 'phone' => '020 555 1234']))->assertStatus(202);
    expect(\App\Models\User::count())->toBe($before);
});
