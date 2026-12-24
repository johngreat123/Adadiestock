<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Services\StockLedger;

function boxPayload(array $extra = []): array
{
    return array_merge([
        'name' => 'Irish Spring Original', 'brand' => 'Irish Spring', 'size' => 'Bar',
        'category_id' => Category::factory()->create()->id,
        'selling_price' => '8.00', 'units_per_box' => 24,
    ], $extra);
}

it('stores pieces per box and converts a box buying price to a per-piece cost', function () {
    actingAsRole(Role::Seller);

    $this->postJson('/api/v1/products', boxPayload(['cost_price_box' => '100.00']))
        ->assertCreated()
        ->assertJsonPath('data.units_per_box', 24)
        ->assertJsonPath('data.cost_price', '4.17'); // 100 / 24 = 4.1666… → 4.17
});

it('records opening stock as a goods receipt so the ledger stays complete', function () {
    actingAsRole(Role::Seller);

    $response = $this->postJson('/api/v1/products', boxPayload(['opening_stock' => 72]))->assertCreated();

    $product = Product::query()->findOrFail($response->json('data.id'));
    $receipt = GoodsReceipt::query()->sole();
    expect($response->json('data.stock_on_hand'))->toBe(72)
        ->and($receipt->notes)->toContain('Opening stock')
        ->and($receipt->items()->sole()->quantity)->toBe(72)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
    // Having history now, the product can only be archived.
    expectApiError($this->deleteJson("/api/v1/products/{$product->id}"), 409, 'PRODUCT_HAS_HISTORY');
});

it('does not allow opening stock on edit', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();

    $this->patchJson("/api/v1/products/{$product->id}", ['opening_stock' => 5])->assertStatus(422)->assertJsonValidationErrors('opening_stock');
});

it('keeps the time an offline sale was made', function () {
    actingAsRole(Role::Seller);
    $id = $this->postJson('/api/v1/products', boxPayload(['opening_stock' => 10]))->json('data.id');
    $madeAt = now()->subHours(3)->startOfMinute();

    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash',
        'sold_at' => $madeAt->toIso8601String(), 'items' => [['product_id' => $id, 'qty' => 1]]])
        ->assertCreated()->assertJsonPath('data.sold_at', $madeAt->toIso8601String());

    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash',
        'sold_at' => now()->addDay()->toIso8601String(), 'items' => [['product_id' => $id, 'qty' => 1]]])
        ->assertStatus(422)->assertJsonValidationErrors('sold_at');
});
