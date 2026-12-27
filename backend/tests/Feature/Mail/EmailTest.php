<?php

use App\Enums\Role;
use App\Mail\ShopMail;
use App\Models\AppNotification;
use App\Models\Product;
use App\Models\User;
use App\Services\StockLedger;
use App\Support\MailSettings;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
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

    // Email only: there is no SMS, so a phone number is refused with a clear message and nothing is sent.
    $this->postJson('/api/v1/auth/forgot', ['login' => '024 111 2222'])->assertStatus(422)
        ->assertJsonPath('errors.login.0', 'Type the email on your account. The code is sent by email (not by SMS).');
    Mail::assertNothingSent();

    $this->postJson('/api/v1/auth/forgot', ['login' => strtoupper($user->email)])->assertOk()->assertJsonPath('data.sent', true);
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
    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD])->assertOk();
    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo($user->email) && str_contains($m->subjectLine, 'sign-in'));

    $this->actingAs($user)->putJson('/api/v1/me/email-prefs', ['prefs' => ['login_alert' => false]])
        ->assertOk()->assertJsonPath('data.prefs.login_alert', false)->assertJsonPath('data.prefs.news', true);
    Mail::fake();
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD])->assertOk();
    Mail::assertNotSent(ShopMail::class, fn (ShopMail $m) => str_contains($m->subjectLine, 'sign-in'));
});

it('emails the person when the developer approves their sign-up', function () {
    $pending = User::factory()->role(Role::Seller)->create(['is_active' => false, 'last_login_at' => null]);
    actingAsRole(Role::Developer);
    $this->postJson("/api/v1/users/{$pending->id}/activate")->assertOk();
    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo($pending->email) && str_contains($m->subjectLine, 'sign in'));
});

// --- Sign-up emails and emailing one person ---

it('welcomes a new sign-up with a code that confirms the email, and tells the account mailbox', function () {
    actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/mail', [
        'host' => 'mail.example.org', 'port' => 465, 'encryption' => 'ssl',
        'account_address' => 'it@example.org', 'account_password' => 'secret-one',
        'info_address' => 'info@example.org', 'info_password' => 'secret-two',
    ])->assertOk();
    $this->app['auth']->forgetGuards();
    Mail::fake();

    $r = $this->postJson('/api/v1/setup', ['shop' => 'Abena Fabrics', 'name' => 'Abena Owusu', 'email' => 'abena@shop.example', 'phone' => '0244556677',
        'password' => 'Secret#123', 'password_confirmation' => 'Secret#123'])->assertCreated();

    $code = null;
    Mail::assertSent(ShopMail::class, function (ShopMail $m) use (&$code) {
        if ($m->hasTo('abena@shop.example') && str_starts_with($m->subjectLine, 'Welcome')) {
            $code = $m->code;

            return $m->shop === 'Abena Fabrics';
        }

        return false;
    });
    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo('it@example.org') && $m->subjectLine === 'New sign-up: Abena Owusu'
        && in_array(['Shop', 'Abena Fabrics'], $m->rows, true) && in_array(['Email', 'abena@shop.example'], $m->rows, true));
    expect($code)->toMatch('/^\d{6}$/');

    // The code from the welcome email confirms the address.
    $this->withToken($r->json('data.token'))->postJson('/api/v1/me/email/verify', ['code' => $code])
        ->assertOk()->assertJsonPath('data.user.email_verified', true);
});

it('lets the developer email one person once their email is confirmed, and shows it in the app too', function () {
    $kofi = User::factory()->role(Role::Seller)->create(['email' => 'kofi@shop.example', 'email_verified_at' => null]);
    actingAsRole(Role::Developer);

    expectApiError($this->postJson('/api/v1/system/messages', ['user_id' => $kofi->id, 'title' => 'Hello', 'body' => 'Hi', 'email' => true]), 422, 'EMAIL_UNVERIFIED');
    Mail::assertNothingSent();
    expect(AppNotification::query()->where('user_id', $kofi->id)->count())->toBe(0);
    $this->getJson('/api/v1/system/status')->assertOk();

    $kofi->forceFill(['email_verified_at' => now()])->save();
    $long = str_repeat('More words here. ', 40);
    $this->postJson('/api/v1/system/messages', ['user_id' => $kofi->id, 'title' => 'Your shop is ready', 'body' => "First part.\n\n{$long}", 'email' => true])
        ->assertOk()->assertJsonPath('data.emailed', true);

    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo('kofi@shop.example') && $m->subjectLine === 'Your shop is ready'
        && $m->lines[0] === 'First part.' && ! $m->automatic && ! isset($m->headers()->text['Auto-Submitted']));
    $note = AppNotification::query()->where('user_id', $kofi->id)->sole();
    expect($note->title)->toBe('Your shop is ready')->and(mb_strlen((string) $note->body))->toBeLessThanOrEqual(300);

    // Without email: only in the app, as before.
    Mail::fake();
    $this->postJson('/api/v1/system/messages', ['user_id' => $kofi->id, 'title' => 'Please update the app'])->assertOk()->assertJsonPath('data.emailed', false);
    Mail::assertNothingSent();
});

it('marks news with an unsubscribe header and keeps the plain text readable', function () {
    User::factory()->role(Role::Seller)->create();
    actingAsRole(Role::Developer);
    $this->postJson('/api/v1/system/news', ['subject' => "What's new", 'body' => "Tom & Jerry's shop can email reports."])->assertOk();

    Mail::assertSent(ShopMail::class, function (ShopMail $m) {
        $text = view('emails.shop-text', $m->buildViewData())->render();

        return $m->bulk && str_contains((string) ($m->headers()->text['List-Unsubscribe'] ?? ''), 'mailto:')
            && str_contains($text, "Tom & Jerry's") && ! str_contains($text, '&#039;') && ! str_contains($text, '&amp;');
    });
});

it('lets the developer email everyone: one copy each, only confirmed emails, never to people who turned it off', function () {
    $ama = User::factory()->role(Role::Seller)->create(['name' => 'Ama Mensah', 'email' => 'ama@shop.example']);
    $kofi = User::factory()->role(Role::Seller)->create(['name' => 'Kofi Boateng', 'email' => 'kofi@shop.example']);
    $esi = User::factory()->role(Role::Seller)->create(['name' => 'Esi Owusu', 'email' => 'esi@shop.example', 'email_verified_at' => null]);
    $yaw = User::factory()->role(Role::Seller)->create(['name' => 'Yaw Darko', 'email' => 'yaw@shop.example']);
    $yaw->forceFill(['email_prefs' => ['news' => false]])->save();
    $gone = User::factory()->role(Role::Seller)->create(['email' => 'gone@shop.example', 'is_active' => false]);
    $dev = actingAsRole(Role::Developer);

    $this->postJson('/api/v1/system/emails', ['audience' => 'all', 'subject' => 'Closed on Friday', 'body' => "Support is closed on Friday.\n\nBack on Monday."])
        ->assertOk()
        ->assertJsonPath('data.emailed', 2)
        ->assertJsonPath('data.unconfirmed', 1)
        ->assertJsonPath('data.unconfirmed_names', ['Esi Owusu'])
        ->assertJsonPath('data.opted_out', 1)
        ->assertJsonPath('data.in_app', 4);

    Mail::assertSent(ShopMail::class, 2);
    foreach (['ama@shop.example' => 'Ama', 'kofi@shop.example' => 'Kofi'] as $address => $first) {
        Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo($address) && count($m->to) === 1 && $m->bulk
            && $m->lines === ['Support is closed on Friday.', 'Back on Monday.'] && str_starts_with($m->after[0], "Hello {$first},"));
    }
    foreach (['esi@shop.example', 'yaw@shop.example', 'gone@shop.example', $dev->email] as $address) {
        Mail::assertNotSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo($address));
    }
    // In the app: everyone active, confirmed email or not; not the blocked person, not the developer.
    expect(AppNotification::query()->where('title', 'Closed on Friday')->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$ama->id, $kofi->id, $esi->id, $yaw->id])->sort()->values()->all());
});

it('lets the developer email only the people they chose', function () {
    $ama = User::factory()->role(Role::Seller)->create(['email' => 'ama@shop.example']);
    $kofi = User::factory()->role(Role::Seller)->create(['email' => 'kofi@shop.example']);
    $esi = User::factory()->role(Role::Seller)->create(['name' => 'Esi Owusu', 'email' => 'esi@shop.example', 'email_verified_at' => null]);
    $kofi->forceFill(['email_prefs' => ['news' => false]])->save(); // chosen by name: still gets it
    User::factory()->role(Role::Seller)->create(['email' => 'other@shop.example']);
    actingAsRole(Role::Developer);

    expectApiError($this->postJson('/api/v1/system/emails', ['audience' => 'chosen', 'user_ids' => [], 'subject' => 'Hello', 'body' => 'Hello there']), 422, 'VALIDATION_FAILED');

    $this->postJson('/api/v1/system/emails', ['audience' => 'chosen', 'user_ids' => [$ama->id, $kofi->id, $esi->id], 'subject' => 'Your stock count', 'body' => 'Please count the stock today.', 'in_app' => false])
        ->assertOk()->assertJsonPath('data.emailed', 2)->assertJsonPath('data.unconfirmed', 1)->assertJsonPath('data.in_app', 0);
    Mail::assertSent(ShopMail::class, 2);
    Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo('kofi@shop.example') && ! $m->bulk);
    Mail::assertNotSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo('other@shop.example') || $m->hasTo('esi@shop.example'));
    expect(AppNotification::query()->where('title', 'Your stock count')->count())->toBe(0);

    // Only people who cannot get email, and not in the app either: a clear no.
    Mail::fake();
    expectApiError($this->postJson('/api/v1/system/emails', ['audience' => 'chosen', 'user_ids' => [$esi->id], 'subject' => 'Hello', 'body' => 'Hello there', 'in_app' => false]), 422, 'NOBODY_TO_EMAIL');
    Mail::assertNothingSent();
});

it('lets only the developer email everyone', function () {
    actingAsRole(Role::Seller);
    $this->postJson('/api/v1/system/emails', ['audience' => 'all', 'subject' => 'Hello', 'body' => 'Hello there'])->assertForbidden();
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

    $raw = json_encode(DB::table('mail_settings')->first());
    expect($raw)->not->toContain('secret-one')->not->toContain('secret-two')
        ->and(MailSettings::current()['info_password'])->toBe('secret-two');

    // Saving again with a blank password keeps the old one.
    $this->putJson('/api/v1/system/mail', ['host' => 'mail.example.org', 'account_password' => ''])->assertOk();
    expect(MailSettings::current()['account_password'])->toBe('secret-one');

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
        ->assertOk()->assertJsonPath('data.emails', 1); // the first seller; never the developer, never the one who turned news off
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
    $this->postJson('/api/v1/system/danger', ['action' => 'zero_stock', 'password' => UserFactory::PASSWORD, 'confirm' => 'clear'])->assertStatus(422)->assertJsonValidationErrors('confirm');

    actingAsRole(Role::Seller);
    $this->postJson('/api/v1/system/danger', ['action' => 'zero_stock', 'password' => UserFactory::PASSWORD, 'confirm' => 'CLEAR'])->assertForbidden();
});

it('sets all stock to zero through the ledger', function () {
    actingAsRole(Role::Seller);
    $a = mailStocked(8);
    $b = mailStocked(3);
    actingAsRole(Role::Developer);
    $this->postJson('/api/v1/system/danger', ['action' => 'zero_stock', 'password' => UserFactory::PASSWORD, 'confirm' => 'CLEAR'])
        ->assertOk()->assertJsonPath('data.products_zeroed', 2);
    expect($a->fresh()->stock_on_hand)->toBe(0)->and($b->fresh()->stock_on_hand)->toBe(0)
        ->and(app(StockLedger::class)->mismatches())->toBeEmpty();
});

it('empties the shop but keeps the developer, and the ledger stays locked afterwards', function () {
    $owner = actingAsRole(Role::Seller);
    $product = mailStocked(5);
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash', 'items' => [['product_id' => $product->id, 'qty' => 1]]])->assertCreated();

    $dev = actingAsRole(Role::Developer);
    $this->postJson('/api/v1/system/danger', ['action' => 'empty_all', 'password' => UserFactory::PASSWORD, 'confirm' => 'CLEAR', 'include_users' => true])
        ->assertOk()->assertJsonPath('data.products_removed', 1);
    expect(Product::query()->count())->toBe(0)
        ->and(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('categories')->count())->toBe(0)
        ->and($owner->fresh()->removed_at)->not->toBeNull()
        ->and($dev->fresh()->removed_at)->toBeNull();

    // Outside the clean-up the ledger is append-only again.
    $other = Product::factory()->create();
    DB::table('stock_movements')->insert(['product_id' => $other->id, 'qty' => 1, 'type' => 'goods_in', 'source_type' => 'x', 'source_id' => 1, 'balance_after' => 1, 'user_id' => $dev->id, 'created_at' => now()]);
    expect(fn () => DB::table('stock_movements')->delete())->toThrow(QueryException::class);
});
