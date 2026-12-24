<?php

use App\Enums\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Support\Str;

function stockedProduct(int $qty, array $attributes = []): Product
{
    $product = Product::factory()->create($attributes);
    test()->postJson('/api/v1/goods-receipts', [
        'items' => [['product_id' => $product->id, 'quantity' => $qty]],
    ])->assertCreated();

    return $product->fresh();
}

function sell(array $items, array $extra = []): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/sales', array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'payment_method' => 'cash',
        'items' => $items,
    ], $extra));
}

// --- Acceptance #1: a sale reduces available stock ---

it('reduces stock and records the sale with a receipt number', function () {
    actingAsRole(Role::Seller);
    $lotion = stockedProduct(10, ['selling_price' => '180.00']);
    $soap = stockedProduct(5, ['selling_price' => '25.50']);

    $response = sell([['product_id' => $lotion->id, 'qty' => 2], ['product_id' => $soap->id, 'qty' => 3]])->assertCreated();

    $response->assertJsonPath('data.total', '436.50')->assertJsonPath('meta.replayed', false);
    expect($response->json('data.number'))->toMatch('/^RCT-\d{4}-000001$/')
        ->and($lotion->fresh()->stock_on_hand)->toBe(8)
        ->and($soap->fresh()->stock_on_hand)->toBe(2)
        ->and(StockMovement::query()->where('type', 'sale')->sum('qty'))->toEqual(-5);
});

it('uses the database price, not one sent by the client', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(3, ['selling_price' => '95.00']);

    sell([['product_id' => $product->id, 'qty' => 1, 'unit_price' => '1.00']], ['total' => '1.00'])
        ->assertCreated()
        ->assertJsonPath('data.total', '95.00')
        ->assertJsonPath('data.items.0.unit_price', '95.00');
});

it('stores the unit price at the time of sale', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(3, ['selling_price' => '100.00']);
    $sale = sell([['product_id' => $product->id, 'qty' => 1]])->json('data.id');

    $this->patchJson("/api/v1/products/{$product->id}", ['selling_price' => '120.00'])->assertOk();

    $this->getJson("/api/v1/sales/{$sale}")->assertJsonPath('data.items.0.unit_price', '100.00');
});

it('merges repeated lines of the same product', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(5);

    sell([['product_id' => $product->id, 'qty' => 1], ['product_id' => $product->id, 'qty' => 2]])
        ->assertCreated()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.qty', 3);
});

it('refuses a sale that exceeds stock and changes nothing', function () {
    actingAsRole(Role::Seller);
    $a = stockedProduct(5);
    $b = stockedProduct(1);

    $response = sell([['product_id' => $a->id, 'qty' => 2], ['product_id' => $b->id, 'qty' => 2]]);

    expectApiError($response, 422, 'STOCK_INSUFFICIENT');
    $response->assertJsonPath("errors.product_{$b->id}.0", "Only 1 {$b->name} left in stock.");
    expect($a->fresh()->stock_on_hand)->toBe(5)->and(Sale::query()->count())->toBe(0);
});

it('refuses archived products', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(5);
    $this->postJson("/api/v1/products/{$product->id}/archive");

    expectApiError(sell([['product_id' => $product->id, 'qty' => 1]]), 422, 'STOCK_INSUFFICIENT');
});

it('records a sale without asking how the customer paid', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(5);

    $r = test()->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'qty' => 2]]])
        ->assertCreated();
    expect($product->fresh()->stock_on_hand)->toBe(3)->and($r->json('data.total'))->not->toBeNull();
});

// --- Acceptance #3: same idempotency key = one sale ---

it('returns the same single sale when a sale is re-submitted', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(5);
    $key = (string) Str::uuid();

    $first = sell([['product_id' => $product->id, 'qty' => 2]], ['idempotency_key' => $key])->assertCreated();
    $again = sell([['product_id' => $product->id, 'qty' => 2]], ['idempotency_key' => strtoupper($key)])->assertOk();

    expect($again->json('data.id'))->toBe($first->json('data.id'))
        ->and($again->json('meta.replayed'))->toBeTrue()
        ->and(Sale::query()->count())->toBe(1)
        ->and($product->fresh()->stock_on_hand)->toBe(3);
});

// --- Receipt numbers ---

it('issues consecutive receipt numbers with no gap after a failed sale', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(2);

    $n1 = sell([['product_id' => $product->id, 'qty' => 1]])->json('data.number');
    sell([['product_id' => $product->id, 'qty' => 5]])->assertStatus(422); // rolled back
    $n2 = sell([['product_id' => $product->id, 'qty' => 1]])->json('data.number');

    expect(substr($n1, -6))->toBe('000001')->and(substr($n2, -6))->toBe('000002');
});

it('lists the day\'s sales with totals per payment method', function () {
    actingAsRole(Role::Seller);
    $product = stockedProduct(10, ['selling_price' => '10.00']);
    sell([['product_id' => $product->id, 'qty' => 1]]);
    sell([['product_id' => $product->id, 'qty' => 2]], ['payment_method' => 'momo', 'momo_ref' => 'MP123']);

    $this->getJson('/api/v1/sales')->assertOk()
        ->assertJsonPath('meta.count', 2)
        ->assertJsonPath('meta.total', '30.00')
        ->assertJsonPath('meta.by_method.momo.total', '20.00');
});
