<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('sets up a fresh shop with two logins that must change their password', function () {
    $this->artisan('shopstock:install', [
        '--shop' => 'Ama Beauty & Provisions', '--owner-name' => 'Ama Mensah', '--owner-email' => 'Ama@Example.com',
        '--owner-phone' => '+233 24 000 0001', '--developer-name' => 'Dev', '--developer-email' => 'dev@example.com',
    ])->expectsOutputToContain('is set up')->assertSuccessful();

    $owner = User::query()->where('email', 'ama@example.com')->sole();
    expect($owner->role->value)->toBe('seller')
        ->and($owner->hasRole('seller'))->toBeTrue()
        ->and($owner->must_change_password)->toBeTrue()
        ->and(Hash::check(config('shopstock.demo_password'), $owner->password))->toBeFalse()
        ->and(User::query()->where('role', 'developer')->count())->toBe(1)
        ->and(Setting::get('business_name'))->toBe('Ama Beauty & Provisions');
});

it('refuses to run on a database that already has accounts', function () {
    User::factory()->seller()->create();

    $this->artisan('shopstock:install', ['--shop' => 'X Shop', '--owner-name' => 'A', '--owner-email' => 'a@x.com', '--owner-phone' => '', '--developer-name' => 'D', '--developer-email' => 'd@x.com'])
        ->assertFailed();
    expect(User::query()->count())->toBe(1);
});
