<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Support\CurrentShop;
use App\Support\LiveEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/** A seller with one product in stock, signed in. */
function stockedShop(string $name, int $qty = 5): array
{
    $user = actingAsRole(Role::Seller, ['name' => $name]);
    $product = Product::factory()->create(['name' => "{$name}'s soap", 'sku' => 'SOAP-1', 'stock_on_hand' => 0]);
    test()->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $product->id, 'quantity' => $qty]]])->assertCreated();

    return [$user, $product->fresh()];
}

function signIn(User $user): void
{
    Sanctum::actingAs($user->fresh());
    CurrentShop::set(null); // the request works it out by itself
}

it('keeps every shop to itself: products, stock, sales, reports and numbers', function () {
    [$ama, $amaSoap] = stockedShop('Ama');
    [$kofi, $kofiSoap] = stockedShop('Kofi', 7); // the same SKU in another shop is fine

    signIn($kofi);
    $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $kofiSoap->id);
    $this->getJson("/api/v1/products/{$amaSoap->id}")->assertNotFound();
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $amaSoap->id, 'qty' => 1]]])->assertStatus(422);
    $kofiSale = $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $kofiSoap->id, 'qty' => 2]]])->assertCreated()->json('data');

    signIn($ama);
    $amaSale = $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $amaSoap->id, 'qty' => 1]]])->assertCreated()->json('data');
    // Each shop counts its own receipt numbers.
    expect(substr($amaSale['number'], -6))->toBe('000001')->and(substr($kofiSale['number'], -6))->toBe('000001');
    $this->getJson('/api/v1/sales')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/sales/{$kofiSale['id']}")->assertNotFound();
    $this->getJson('/api/v1/reports/stock')->assertOk()->assertJsonPath('data.totals.products', 1)->assertJsonPath('data.totals.units', 4);
    expect(Sale::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('asks a person without a shop to create one, and gives them their own', function () {
    $user = actingAsRole(Role::Seller, ['shop_id' => null]);
    expectApiError($this->getJson('/api/v1/products'), 409, 'SHOP_REQUIRED');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.needs_shop', true)->assertJsonPath('data.shop', null);

    $this->postJson('/api/v1/shop', ['name' => "Efua's Corner"])->assertCreated()
        ->assertJsonPath('data.user.needs_shop', false)->assertJsonPath('data.user.shop.name', "Efua's Corner");
    expect(Shop::query()->where('owner_id', $user->id)->count())->toBe(1);
    $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.business_name', "Efua's Corner");
    expectApiError($this->postJson('/api/v1/shop', ['name' => 'Second']), 409, 'SHOP_EXISTS');

    // Renaming in Settings renames only this shop.
    $this->patchJson('/api/v1/settings', ['business_name' => 'Efua Stores'])->assertOk()->assertJsonPath('data.business_name', 'Efua Stores');
    expect(Shop::query()->find($user->fresh()->shop_id)->name)->toBe('Efua Stores');
});

it('lets the developer see every shop, hide one and show it again', function () {
    [$ama] = stockedShop('Ama');
    $dev = actingAsRole(Role::Developer);
    $this->getJson('/api/v1/system/shops')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.products', 1);
    $this->postJson("/api/v1/system/shops/{$ama->shop_id}/hide", ['reason' => 'Unpaid'])->assertOk()->assertJsonPath('data.hidden', true);

    signIn($ama);
    expectApiError($this->getJson('/api/v1/products'), 423, 'SHOP_HIDDEN');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.shop.hidden', true)->assertJsonPath('data.shop.hidden_reason', 'Unpaid');

    Sanctum::actingAs($dev);
    $this->postJson("/api/v1/system/shops/{$ama->shop_id}/show")->assertOk()->assertJsonPath('data.hidden', false);
    signIn($ama);
    $this->getJson('/api/v1/products')->assertOk();

    // Not for shop people.
    expect($this->getJson('/api/v1/system/shops')->status())->toBe(403);
});

it('removes a shop with everything in it, only when its name is typed', function () {
    [$ama, $soap] = stockedShop('Ama');
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $soap->id, 'qty' => 1]]])->assertCreated();
    [$kofi] = stockedShop('Kofi');
    $shopId = $ama->shop_id;

    actingAsRole(Role::Developer);
    $this->deleteJson("/api/v1/system/shops/{$shopId}", ['confirm' => 'wrong'])->assertStatus(422);
    $this->deleteJson("/api/v1/system/shops/{$shopId}", ['confirm' => Shop::query()->find($shopId)->name])->assertOk()
        ->assertJsonPath('data.removed.products', 1)->assertJsonPath('data.removed.sales', 1);

    expect(Shop::query()->find($shopId))->toBeNull()
        ->and($ama->fresh()->shop_id)->toBeNull()
        ->and(DB::table('stock_movements')->where('shop_id', $shopId)->count())->toBe(0)
        ->and(DB::table('products')->where('shop_id', $kofi->shop_id)->count())->toBe(1); // the other shop is untouched
    signIn($ama);
    expectApiError($this->getJson('/api/v1/products'), 409, 'SHOP_REQUIRED');
});

it('tells only the shop it happened in about a sale, live', function () {
    [$ama, $soap] = stockedShop('Ama');
    [$kofi] = stockedShop('Kofi');
    $after = ActivityLog::query()->max('id');
    signIn($ama);
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $soap->id, 'qty' => 1]]])->assertCreated();

    $a = $after;
    $k = $after;
    $forAma = collect(LiveEvents::activity($a, $ama->fresh()))->pluck('action');
    $forKofi = collect(LiveEvents::activity($k, $kofi->fresh()))->pluck('action');
    expect($forAma)->toContain('sale.created')->and($forKofi)->not->toContain('sale.created');
});

it('gives a later sign-up the shop they named, ready once they are approved', function () {
    User::factory()->seller()->withShop()->create(); // the first owner exists
    $this->postJson('/api/v1/setup', ['shop' => 'Abena Fabrics', 'name' => 'Abena Owusu', 'email' => 'abena@shop.example', 'phone' => '0244556677', 'password' => 'Secret#123', 'password_confirmation' => 'Secret#123'])
        ->assertStatus(202)->assertJsonPath('data.pending', true);
    $abena = User::query()->where('email', 'abena@shop.example')->firstOrFail();
    expect($abena->is_active)->toBeFalse()
        ->and(Shop::query()->find($abena->shop_id)?->name)->toBe('Abena Fabrics')
        ->and(Shop::query()->find($abena->shop_id)?->owner_id)->toBe($abena->id);
});
