<?php

use App\Models\User;
use App\Services\AccountService;
use App\Support\Phone;
use Database\Factories\UserFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;

function loginWith(string $login, string $password = UserFactory::PASSWORD): TestResponse
{
    return test()->postJson('/api/v1/auth/login', ['login' => $login, 'password' => $password, 'device_name' => 'pest']);
}

it('signs in with a phone number written in any common way', function (string $typed) {
    User::factory()->seller()->create(['email' => 'ama@shop.test', 'phone' => '024 123 4567']);

    loginWith($typed)->assertOk()->assertJsonPath('data.user.email', 'ama@shop.test');
})->with(['0241234567', '024 123 4567', '+233 24 123 4567', '233241234567', '024-123-4567']);

it('signs in with an email in the same box', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test', 'phone' => '0241234567']);

    loginWith(' AMA@shop.test ')->assertOk();
});

it('still accepts the old email field', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test']);

    $this->postJson('/api/v1/auth/login', ['email' => 'ama@shop.test', 'password' => UserFactory::PASSWORD])->assertOk();
});

it('gives the same error for an unknown phone and a wrong password', function () {
    User::factory()->seller()->create(['phone' => '0241234567']);

    $a = loginWith('0209999999')->assertStatus(401)->json('message');
    $b = loginWith('0241234567', 'Wrong-pass-123')->assertStatus(401)->json('message');
    expect($a)->toBe($b);
});

it('locks the account after repeated wrong passwords by phone', function () {
    $user = User::factory()->seller()->create(['phone' => '0241234567']);

    foreach (range(1, 5) as $i) {
        loginWith('0241234567', 'Wrong-pass-123');
    }
    expect($user->fresh()->isLocked())->toBeTrue();
});

it('requires an email or phone', function () {
    $this->postJson('/api/v1/auth/login', ['password' => 'x'])->assertStatus(422);
});

it('keeps phone numbers unique and frees them when a user is removed', function () {
    $dev = User::factory()->developer()->create();
    $ama = User::factory()->seller()->create(['phone' => '0241234567']);
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->actingAs($dev)->postJson('/api/v1/users', ['name' => 'Kofi', 'email' => 'kofi@shop.test', 'phone' => '+233 24 123 4567', 'role' => 'seller'])
        ->assertStatus(422)->assertJsonValidationErrors('phone');

    app(AccountService::class)->remove($dev, $ama);
    expect($ama->fresh()->phone)->toBeNull();
});

it('keeps Ghana numbers only: exactly 10 digits starting 02, 03 or 05', function () {
    foreach (['024 123 4567', '+233 24 123 4567', '233241234567', '00233 24 123 4567', '24 123 4567', '(020) 512-3456'] as $ok) {
        expect(Phone::normalize($ok))->toBe(str_contains($ok, '020') ? '0205123456' : '0241234567');
    }
    expect(Phone::normalize('0302 123 456'))->toBe('0302123456');
    foreach (['000000000002124555', '47856125668955', '0000000000', '0141234567', '024123456', '02412345678', '+44 7700 900123', '12', '024-abc-4567'] as $bad) {
        expect(Phone::normalize($bad))->toBeNull();
    }
});

it('refuses a wrong phone number at sign-up, with a clear message', function () {
    $this->postJson('/api/v1/setup', ['shop' => 'Ama Drinks', 'name' => 'Ama Mensah', 'email' => 'ama@shop.example', 'phone' => '47856125668955', 'password' => 'Secret2027x', 'password_confirmation' => 'Secret2027x'])
        ->assertStatus(422)->assertJsonPath('errors.phone.0', Phone::MESSAGE);
});
