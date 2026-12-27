<?php

use App\Enums\Role;
use App\Models\MailLog;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Carbon;

it('confirms the email with a 6-digit code, one code each 30 seconds', function () {
    $user = actingAsRole(Role::Seller, ['email_verified_at' => null]);
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.email_verified', false);

    $first = $this->postJson('/api/v1/me/email/code')->assertOk()->assertJsonPath('data.resend_in', 30)->json('data');
    expect(MailLog::query()->where('subject', 'like', '%your ShopStock email code')->count())->toBe(1);
    $again = $this->postJson('/api/v1/me/email/code');
    expectApiError($again, 429, 'CODE_JUST_SENT');
    expect((int) $again->json('errors.resend_in.0'))->toBeGreaterThan(0)->toBeLessThanOrEqual(30);

    $wrong = $first['local_code'] === '000000' ? '111111' : '000000';
    expectApiError($this->postJson('/api/v1/me/email/verify', ['code' => $wrong]), 422, 'CODE_WRONG');

    // After 30 seconds a new code may be asked for; only the newest works.
    Carbon::setTestNow(now()->addSeconds(31));
    $second = $this->postJson('/api/v1/me/email/code')->assertOk()->json('data');
    if ($second['local_code'] !== $first['local_code']) {
        expectApiError($this->postJson('/api/v1/me/email/verify', ['code' => $first['local_code']]), 422, 'CODE_WRONG');
    }
    $this->postJson('/api/v1/me/email/verify', ['code' => $second['local_code']])->assertOk()->assertJsonPath('data.user.email_verified', true);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
    Carbon::setTestNow();
});

it('sends nothing by email, exports nothing and closes nothing until the email is confirmed', function () {
    actingAsRole(Role::Seller, ['email_verified_at' => null]);
    expectApiError($this->postJson('/api/v1/mail/export', ['to' => ['someone@shop.example'], 'files' => ['stock_csv']]), 403, 'EMAIL_UNVERIFIED');
    expectApiError($this->getJson('/api/v1/me/export'), 403, 'EMAIL_UNVERIFIED');
    expectApiError($this->deleteJson('/api/v1/me', ['password' => 'password', 'confirm' => 'DELETE']), 403, 'EMAIL_UNVERIFIED');
});

it('exports only the person\'s own data', function () {
    $other = actingAsRole(Role::Seller);
    Product::factory()->create(['name' => 'Not mine']);
    $me = actingAsRole(Role::Seller);
    Product::factory()->create(['name' => 'Mine']);

    $res = $this->get('/api/v1/me/export')->assertOk();
    expect($res->headers->get('Content-Disposition'))->toContain('attachment');
    $data = json_decode($res->getContent(), true);
    expect($data['account']['email'])->toBe($me->email)
        ->and(collect($data['products'])->pluck('name')->all())->toBe(['Mine'])
        ->and($data['shop']['id'])->toBe($me->shop_id);
});

it('closes the account with the password, and its shop goes with it', function () {
    $me = actingAsRole(Role::Seller);
    Product::factory()->create();
    $shopId = $me->shop_id;

    $this->deleteJson('/api/v1/me', ['password' => 'wrong-one', 'confirm' => 'DELETE'])->assertStatus(422);
    $this->deleteJson('/api/v1/me', ['password' => UserFactory::PASSWORD, 'confirm' => 'DELETE'])->assertOk();
    expect($me->fresh()->removed_at)->not->toBeNull()
        ->and(Shop::query()->find($shopId))->toBeNull()
        ->and(Product::query()->withoutGlobalScopes()->where('shop_id', $shopId)->count())->toBe(0);
});

it('waits 30 seconds, not a minute, before another password code', function () {
    User::factory()->seller()->create(['email' => 'ama@shop.test']);
    $this->postJson('/api/v1/auth/forgot', ['login' => 'ama@shop.test'])->assertOk()->assertJsonPath('data.resend_in', 30);
    $count = fn () => MailLog::query()->where('subject', 'like', '%reset code')->count();
    expect($count())->toBe(1);
    $this->postJson('/api/v1/auth/forgot', ['login' => 'ama@shop.test'])->assertOk();
    expect($count())->toBe(1);
    Carbon::setTestNow(now()->addSeconds(31));
    $this->postJson('/api/v1/auth/forgot', ['login' => 'ama@shop.test'])->assertOk();
    expect($count())->toBe(2);
    Carbon::setTestNow();
});
