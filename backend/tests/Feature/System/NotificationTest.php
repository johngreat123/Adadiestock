<?php

use App\Enums\Role;
use App\Models\AppNotification;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function notifyStocked(int $qty): Product
{
    $product = Product::factory()->create();
    test()->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $product->id, 'quantity' => $qty]]])->assertCreated();

    return $product->fresh();
}

it('tells other shop users about a sale and warns when stock runs low or out', function () {
    $ama = actingAsRole(Role::Seller, ['last_login_at' => now()]);
    $kofi = User::factory()->role(Role::Seller)->create(['last_login_at' => now(), 'shop_id' => $ama->shop_id]); // same shop
    $stranger = User::factory()->role(Role::Seller)->create(['last_login_at' => now()]); // no shop of hers
    $product = notifyStocked(6);
    AppNotification::query()->delete(); // ignore the stock-added notices
    $product->forceFill(['reorder_level' => 3])->save();

    test()->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'qty' => 4]]])->assertCreated();
    expect(AppNotification::query()->where('user_id', $kofi->id)->pluck('type')->sort()->values()->all())->toBe(['sale.created', 'stock.low'])
        ->and(AppNotification::query()->where('user_id', $ama->id)->pluck('type')->all())->toBe(['stock.low']) // not her own sale
        ->and(AppNotification::query()->where('user_id', $stranger->id)->exists())->toBeFalse(); // another shop hears nothing

    test()->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'qty' => 2]]])->assertCreated();
    expect(AppNotification::query()->where('user_id', $ama->id)->where('type', 'stock.out')->exists())->toBeTrue();
});

it('lists, counts and marks notifications as read, only your own', function () {
    $me = actingAsRole(Role::Seller);
    $other = User::factory()->role(Role::Seller)->create();
    AppNotification::query()->create(['user_id' => $me->id, 'type' => 'stock.low', 'title' => 'Low']);
    AppNotification::query()->create(['user_id' => $other->id, 'type' => 'stock.low', 'title' => 'Not mine']);

    $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.unread', 1);
    $this->postJson('/api/v1/notifications/read')->assertOk()->assertJsonPath('data.unread', 0);
    expect(AppNotification::query()->where('user_id', $other->id)->whereNull('read_at')->count())->toBe(1);
});

it('streams new notifications as server-sent events', function () {
    $me = actingAsRole(Role::Seller);
    $old = AppNotification::query()->create(['user_id' => $me->id, 'type' => 'stock.low', 'title' => 'Seen already']);
    $new = AppNotification::query()->create(['user_id' => $me->id, 'type' => 'stock.out', 'title' => 'Soap is out of stock']);

    $r = $this->get('/api/v1/notifications/stream?once=1', ['Last-Event-ID' => (string) $old->id]);
    $r->assertOk();
    expect($r->headers->get('Content-Type'))->toContain('text/event-stream');
    $body = $r->streamedContent();
    expect($body)->toContain("id: {$new->id}\nevent: notification")->toContain('Soap is out of stock')->not->toContain('Seen already');
});

it('tells the developer about a new sign-up', function () {
    config(['shopstock.developer' => ['name' => 'Support', 'email' => 'dev@plug.test', 'password' => 'Dev-Secret-2026!']]);
    $pw = ['password' => 'Kente-Market-77', 'password_confirmation' => 'Kente-Market-77'];
    $this->postJson('/api/v1/setup', ['shop' => 'Plug', 'name' => 'Ama', 'email' => 'ama@example.com', 'phone' => '0241110001'] + $pw)->assertCreated();
    User::query()->where('email', 'dev@plug.test')->update(['last_login_at' => now()]);
    $this->postJson('/api/v1/setup', ['name' => 'Kofi', 'email' => 'kofi@example.com', 'phone' => '0241110002'] + $pw)->assertStatus(202);

    $dev = User::query()->where('email', 'dev@plug.test')->sole();
    expect(AppNotification::query()->where('user_id', $dev->id)->where('type', 'user.pending')->value('title'))->toBe('Kofi signed up');
});

it('closes the "waiting for approval" alert when the account is approved', function () {
    config(['shopstock.developer' => ['name' => 'Support', 'email' => 'dev@plug.test', 'password' => 'Dev-Secret-2026!']]);
    $pw = ['password' => 'Shop-Strong-2026', 'password_confirmation' => 'Shop-Strong-2026'];
    $this->postJson('/api/v1/setup', ['shop' => 'Plug', 'name' => 'Ama', 'email' => 'ama@example.com', 'phone' => '0241110001'] + $pw)->assertCreated();
    User::query()->where('email', 'dev@plug.test')->update(['last_login_at' => now()]);
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/setup', ['name' => 'Kofi Mensah', 'email' => 'kofi@example.com', 'phone' => '0241110002'] + $pw)->assertStatus(202);

    $dev = User::query()->where('email', 'dev@plug.test')->sole();
    $kofi = User::query()->where('email', 'kofi@example.com')->sole();
    $alert = AppNotification::query()->where('user_id', $dev->id)->where('type', 'user.pending')->sole();
    expect($alert->read_at)->toBeNull();

    $dev->forceFill(['must_change_password' => false])->save();
    Sanctum::actingAs($dev->fresh());
    $this->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 1);
    $this->postJson("/api/v1/users/{$kofi->id}/activate")->assertOk();

    $alert->refresh();
    expect($alert->type)->toBe('user.approved')
        ->and($alert->title)->toBe('Kofi Mensah was approved ✓')
        ->and($alert->read_at)->not->toBeNull();
    $this->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);
});

it('never gives a notification a link to another site', function () {
    foreach (['/sales/5' => '/sales/5', '/support?user=3#users' => '/support?user=3#users', 'https://evil.example' => null, '//evil.example' => null,
        '/\\evil.example' => null, 'javascript:alert(1)' => null, '/ok path' => null, '' => null] as $in => $out) {
        expect(AppNotification::inApp($in))->toBe($out);
    }
    $user = actingAsRole(Role::Seller);
    AppNotification::query()->create(['user_id' => $user->id, 'type' => 'x', 'title' => 'Hi', 'link' => '//evil.example/path']);
    $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.0.link', null);
});
