<?php

use App\Enums\Role;
use App\Models\Product;
use App\Services\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function shopWithSale(int $stock = 10, int $sold = 4): array
{
    actingAsRole(Role::Seller);
    $product = Product::factory()->create(['selling_price' => '25.00']);
    test()->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $product->id, 'quantity' => $stock]]])->assertCreated();
    $sale = test()->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash',
        'items' => [['product_id' => $product->id, 'qty' => $sold]]])->assertCreated()->json('data');

    return [$product, $sale];
}

// --- Returns ---

it('puts returned items back in stock and reports the refund', function () {
    [$product, $sale] = shopWithSale();

    $response = $this->postJson("/api/v1/sales/{$sale['id']}/returns", [
        'reason' => 'Wrong size', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 2]],
    ])->assertOk();

    $response->assertJsonPath('meta.refund', '50.00')->assertJsonPath('data.status', 'partially_returned')
        ->assertJsonPath('data.items.0.returned_qty', 2);
    expect($product->fresh()->stock_on_hand)->toBe(8);
});

it('records a damaged return as returned and damaged, without adding stock', function () {
    [$product, $sale] = shopWithSale();

    $this->postJson("/api/v1/sales/{$sale['id']}/returns", [
        'reason' => 'Leaking bottle', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 1, 'restock' => false]],
    ])->assertOk();

    expect($product->fresh()->stock_on_hand)->toBe(6)
        ->and((int) DB::table('stock_movements')->where('type', 'damage')->sum('qty'))->toBe(-1)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

it('refuses to return more than was sold', function () {
    [, $sale] = shopWithSale();
    $item = $sale['items'][0]['id'];

    $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'x x x', 'items' => [['sale_item_id' => $item, 'qty' => 3]]])->assertOk();
    $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'x x x', 'items' => [['sale_item_id' => $item, 'qty' => 2]]])
        ->assertStatus(422)->assertJsonPath('errors', ['items.0.qty' => ['Only 1 can still be returned.']]);
});

it('marks the sale returned when everything came back', function () {
    [, $sale] = shopWithSale(10, 2);

    $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'Changed mind', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 2]]])
        ->assertOk()->assertJsonPath('data.status', 'returned');
});

// --- Adjustments ---

it('applies adjustments immediately and logs the reason', function () {
    [$product] = shopWithSale(10, 0 + 1);

    $this->postJson('/api/v1/stock-adjustments', ['product_id' => $product->id, 'type' => 'damage', 'qty' => 2, 'reason' => 'Dropped'])
        ->assertCreated()->assertJsonPath('data.qty', -2)->assertJsonMissingPath('data.status');

    expect($product->fresh()->stock_on_hand)->toBe(7)
        ->and(\App\Models\ActivityLog::query()->where('action', 'stock.adjustment_applied')->latest('id')->first()->new_values['reason'])->toBe('Dropped');
});

it('requires a reason', function () {
    [$product] = shopWithSale();

    $this->postJson('/api/v1/stock-adjustments', ['product_id' => $product->id, 'type' => 'found', 'qty' => 1])
        ->assertStatus(422)->assertJsonPath('errors.reason.0', 'A reason is required for every adjustment.');
});

it('never lets an adjustment take stock below zero', function () {
    [$product] = shopWithSale(3, 1);

    expectApiError($this->postJson('/api/v1/stock-adjustments', ['product_id' => $product->id, 'type' => 'damage', 'qty' => 5, 'reason' => 'Flood']), 422, 'STOCK_INSUFFICIENT');
    expect($product->fresh()->stock_on_hand)->toBe(2);
});

// --- Stock count ---

it('turns a stock count into corrections for the differences only', function () {
    actingAsRole(Role::Seller);
    [$a, $b] = Product::factory()->count(2)->create()->all();
    $this->postJson('/api/v1/goods-receipts', ['items' => [
        ['product_id' => $a->id, 'quantity' => 10], ['product_id' => $b->id, 'quantity' => 5],
    ]])->assertCreated();

    $this->postJson('/api/v1/stock-counts', ['reason' => 'Friday count', 'items' => [
        ['product_id' => $a->id, 'counted' => 8], ['product_id' => $b->id, 'counted' => 5],
    ]])->assertOk()->assertJsonPath('meta.corrections', 1)->assertJsonPath('data.0.qty', -2);

    expect($a->fresh()->stock_on_hand)->toBe(8)->and($b->fresh()->stock_on_hand)->toBe(5)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});
