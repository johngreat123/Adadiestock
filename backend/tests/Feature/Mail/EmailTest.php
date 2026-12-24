<?php

use App\Enums\Role;
use App\Mail\ShopMail;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

function mailStocked(int $qty): Product
{
    $product = Product::factory()->create();
    test()->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $product->id, 'quantity' => $qty]]])->assertCreated();

    return $product->fresh();
}

function lastCode(): string
{
    $code = null;
    Mail::assertSent(ShopMail::class, function (ShopMail $m) use (&$code) {
        $code = $m->code;

        return $m->code !== null;
    });

    return (string) $code;
}

beforeEach(fn () => Mail::fake());

// --- Forgot password by email code ---

it('emails a reset code and lets the person choose a new password with it', function () {
    $user = User::factory()->role(Role::Seller)->create(['phone' => '0241112222']);
    $user->createToken('old-phone');

    $this->postJson('/api/v1/auth/forgot', ['login' => '024 111 2222'])->assertOk()->assertJsonPath('data.sent', true);
    $code = lastCode();
    expect($code)->toMatch('/^\d{6}$/')
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->value('token'))->not->toBe($code);

    $this->postJson('/api/v1/auth/reset', ['login' => $user->email, 'code' => $code, 'password' => 'NewPass2027', 'password_confirmation' => 'NewPass2027'])
        ->assertOk();
    expect($user->fresh()->tokens()->count())->toBe(0);
    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'NewPass2027'])->assertOk();

    // A code works only once.
    expectApiError($this->postJson('/api/v1/auth/reset', ['login' => $user->email, 'code' => $code, 'password' => 'Other2027x', 'password_confirmation' => 'Other2027x']), 422, 'RESET_CODE_INVALID');
});

it('gives the same answer for unknown accounts and refuses wrong or expired codes', function () {
    $this->postJson('/api/v1/auth/forgot', ['login' => 'nobody@example.com'])->assertOk()->assertJsonPath('data.sent', true);
    Mail::assertNothingSent();

    $user = User::factory()->role(Role::Seller)->create();
    $this->postJson('/api/v1/auth/forgot', ['login' => $user->email])->assertOk();
    $code = lastCode();
    $wrong = $code === '111111' ? '222222' : '111111';
    expectApiError($this->postJson('/api/v1/auth/reset', ['login' => $user->email, 'code' => $wrong, 'password' => 'NewPass2027', 'password_confirmation' => 'NewPass2027']), 422, 'RESET_CODE_INVALID');

    DB::table('password_reset_tokens')->where('email', $user->email)->update(['created_at' => now()->subMinutes(16)]);
    expectApiError($this->postJson('/api/v1/auth/reset', ['login' => $user->email, 'code' => $code, 'password' => 'NewPass2027', 'password_confirmation' => 'NewPass2027']), 422, 'RESET_CODE_INVALID');
});

it('stops guessing after five wrong codes', function () {
    $user = User::factory()->role(Role::Seller)->create();
    $this->postJson('/api/v1/auth/forgot', ['login' => $user->email]);
    $code = lastCode();
    $wrong = $code === '111111' ? '222222' : '111111';
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/reset', ['login' => $user->email, 'code' => $wrong, 'password' => 'NewPass2027', 'password_confirmation' => 'NewPass2027']);
    }
    expectApiError($this->postJson('/api/v1/auth/reset', ['login' => $user->email, 'code' => $code, 'password' => 'NewPass2027', 'password_confirmation' => 'NewPass2027']), 422, 'RESET_CODE_INVALID');
});

// --- Automatic emails and personal choices ---

it('sends a sign-in alert unless the person switched it off', function () {
    $user = User::factory()->role(Role::Seller)->create();
    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => \Database\Factories\UserFactory::PASSWORD])->assertOk();
    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo($user->email) && str_contains($m->subjectLine, 'sign-in'));

    $this->actingAs($user)->putJson('/api/v1/me/email-prefs', ['prefs' => ['login_alert' => false]])
        ->assertOk()->assertJsonPath('data.prefs.login_alert', false)->assertJsonPath('data.prefs.news', true);
    Mail::fake();
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => \Database\Factories\UserFactory::PASSWORD])->assertOk();
    Mail::assertNotSent(ShopMail::class, fn (ShopMail $m) => str_contains($m->subjectLine, 'sign-in'));
});

it('emails the person when the developer approves their sign-up', function () {
    $pending = User::factory()->role(Role::Seller)->create(['is_active' => false, 'last_login_at' => null]);
    actingAsRole(Role::Developer);
    $this->postJson("/api/v1/users/{$pending->id}/activate")->assertOk();
    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo($pending->email) && str_contains($m->subjectLine, 'sign in'));
});

// --- Developer email settings ---

it('lets the developer save email settings without ever showing the passwords', function () {
    actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/mail', [
        'host' => 'mail.example.org', 'port' => 465, 'encryption' => 'ssl',
        'account_address' => 'it@example.org', 'account_password' => 'secret-one',
        'info_address' => 'info@example.org', 'info_password' => 'secret-two',
        'events' => ['login_alert' => false],
    ])->assertOk()
        ->assertJsonPath('data.account_password_set', true)
        ->assertJsonPath('data.ready', true)
        ->assertJsonPath('data.events.login_alert', false)
        ->assertJsonMissingPath('data.account_password');

    $raw = json_encode(Setting::get('mail'));
    expect($raw)->not->toContain('secret-one')->not->toContain('secret-two')
        ->and(\App\Support\MailSettings::current()['info_password'])->toBe('secret-two');

    // Saving again with a blank password keeps the old one.
    $this->putJson('/api/v1/system/mail', ['host' => 'mail.example.org', 'account_password' => ''])->assertOk();
    expect(\App\Support\MailSettings::current()['account_password'])->toBe('secret-one');

    $this->postJson('/api/v1/system/mail/test', ['to' => 'dev@example.org', 'sender' => 'account'])->assertOk();
    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo('dev@example.org') && ($m->from[0]['address'] ?? null) === 'it@example.org');

    actingAsRole(Role::Seller);
    $this->getJson('/api/v1/system/mail')->assertForbidden();
    $this->putJson('/api/v1/system/mail', ['host' => 'evil.example'])->assertForbidden();
});

it('sends news to everyone who wants it', function () {
    User::factory()->role(Role::Seller)->create();
    User::factory()->role(Role::Seller)->create(['email_prefs' => ['news' => false]]);
    actingAsRole(Role::Developer);
    $this->postJson('/api/v1/system/news', ['subject' => 'New: email reports', 'body' => "You can now email reports.\n\nTry it in Reports."])
        ->assertOk()->assertJsonPath('data.emails', 2); // the first seller and the developer
});

// --- Emailing reports ---

it('emails reports as PDF and CSV, without buying prices when sent to someone else', function () {
    $owner = actingAsRole(Role::Seller);
    $product = mailStocked(10);
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash', 'items' => [['product_id' => $product->id, 'qty' => 3]]])->assertCreated();

    $this->postJson('/api/v1/mail/export', ['to' => ['supplier@example.org'], 'files' => ['sales_pdf', 'stock_csv'], 'message' => 'Here is the stock.'])
        ->assertOk()->assertJsonPath('data.sent', true);
    Mail::assertSent(ShopMail::class, function (ShopMail $m) {
        $csv = collect($m->files)->firstWhere('mime', 'text/csv')['data'] ?? '';

        return $m->hasTo('supplier@example.org') && count($m->files) === 2
            && str_contains($csv, 'Received (pcs)') && ! str_contains($csv, 'buying');
    });

    $this->postJson('/api/v1/mail/export', ['to' => ['x@example.org'], 'files' => ['photos']])->assertStatus(422);
});

it('shows received, sold and remaining for every product', function () {
    actingAsRole(Role::Seller);
    $product = mailStocked(12);
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash', 'items' => [['product_id' => $product->id, 'qty' => 5]]])->assertCreated();

    $row = collect($this->getJson('/api/v1/reports/stock')->assertOk()->json('data.products'))->firstWhere('id', $product->id);
    expect($row['received_qty'])->toBe(12)->and($row['sold_qty'])->toBe(5)->and($row['stock_on_hand'])->toBe(7);
});

// --- Danger zone ---

it('needs the developer password and the word CLEAR', function () {
    actingAsRole(Role::Developer);
    $this->postJson('/api/v1/system/danger', ['action' => 'zero_stock', 'password' => 'wrong', 'confirm' => 'CLEAR'])->assertStatus(422)->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/system/danger', ['action' => 'zero_stock', 'password' => \Database\Factories\UserFactory::PASSWORD, 'confirm' => 'clear'])->assertStatus(422)->assertJsonValidationErrors('confirm');

    actingAsRole(Role::Seller);
    $this->postJson('/api/v1/system/danger', ['action' => 'zero_stock', 'password' => \Database\Factories\UserFactory::PASSWORD, 'confirm' => 'CLEAR'])->assertForbidden();
});

it('sets all stock to zero through the ledger', function () {
    actingAsRole(Role::Seller);
    $a = mailStocked(8);
    $b = mailStocked(3);
    actingAsRole(Role::Developer);
    $this->postJson('/api/v1/system/danger', ['action' => 'zero_stock', 'password' => \Database\Factories\UserFactory::PASSWORD, 'confirm' => 'CLEAR'])
        ->assertOk()->assertJsonPath('data.products_zeroed', 2);
    expect($a->fresh()->stock_on_hand)->toBe(0)->and($b->fresh()->stock_on_hand)->toBe(0)
        ->and(app(\App\Services\StockLedger::class)->mismatches())->toBeEmpty();
});

it('empties the shop but keeps the developer, and the ledger stays locked afterwards', function () {
    $owner = actingAsRole(Role::Seller);
    $product = mailStocked(5);
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash', 'items' => [['product_id' => $product->id, 'qty' => 1]]])->assertCreated();

    $dev = actingAsRole(Role::Developer);
    $this->postJson('/api/v1/system/danger', ['action' => 'empty_all', 'password' => \Database\Factories\UserFactory::PASSWORD, 'confirm' => 'CLEAR', 'include_users' => true])
        ->assertOk()->assertJsonPath('data.products_removed', 1);
    expect(Product::query()->count())->toBe(0)
        ->and(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('categories')->count())->toBe(0)
        ->and($owner->fresh()->removed_at)->not->toBeNull()
        ->and($dev->fresh()->removed_at)->toBeNull();

    // Outside the clean-up the ledger is append-only again.
    $other = Product::factory()->create();
    DB::table('stock_movements')->insert(['product_id' => $other->id, 'qty' => 1, 'type' => 'goods_in', 'source_type' => 'x', 'source_id' => 1, 'balance_after' => 1, 'user_id' => $dev->id, 'created_at' => now()]);
    expect(fn () => DB::table('stock_movements')->delete())->toThrow(\Illuminate\Database\QueryException::class);
});
