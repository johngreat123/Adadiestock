<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\StockMovement;

// --- Acceptance #4 (rewritten for receive-goods): only good units enter stock ---

it('adds only undamaged units to stock and records the damaged ones', function () {
    actingAsRole(Role::Seller);
    $lotion = Product::factory()->create();
    $soap = Product::factory()->create();

    $response = $this->postJson('/api/v1/goods-receipts', [
        'received_on' => now()->toDateString(),
        'items' => [
            ['product_id' => $lotion->id, 'quantity' => 24, 'damaged' => 2],
            ['product_id' => $soap->id, 'quantity' => 12],
        ],
    ])->assertCreated();

    $response->assertJsonPath('data.totals.quantity', 36)
        ->assertJsonPath('data.totals.damaged', 2)
        ->assertJsonPath('data.totals.good', 34);
    expect($response->json('data.reference'))->toMatch('/^GRN-\d{4}-0001$/')
        ->and($lotion->fresh()->stock_on_hand)->toBe(22)
        ->and($soap->fresh()->stock_on_hand)->toBe(12)
        ->and(StockMovement::query()->where('type', 'goods_in')->sum('qty'))->toEqual(34)
        ->and(ActivityLog::query()->where('action', 'goods.received')->exists())->toBeTrue();
});

it('writes no movement for a line where everything arrived damaged', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();

    $this->postJson('/api/v1/goods-receipts', [
        'items' => [['product_id' => $product->id, 'quantity' => 3, 'damaged' => 3]],
    ])->assertCreated();

    expect($product->fresh()->stock_on_hand)->toBe(0)->and(StockMovement::query()->count())->toBe(0);
});

it('refuses damaged greater than quantity, duplicates and future dates', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();

    $this->postJson('/api/v1/goods-receipts', [
        'received_on' => now()->addDay()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'damaged' => 3],
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ])->assertStatus(422)->assertJsonValidationErrors(['received_on', 'items.0.damaged', 'items.1.product_id']);
});

it('refuses archived products', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create(['archived_at' => now(), 'is_active' => false]);

    $response = $this->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $product->id, 'quantity' => 5]],
    ]);

    expectApiError($response, 422, 'VALIDATION_FAILED');
    $response->assertJsonValidationErrors('items.0.product_id');
    expect($product->fresh()->stock_on_hand)->toBe(0);
});

it('lists receipts newest first with totals', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();
    foreach (['2026-12-01', '2026-12-20'] as $day) {
        $this->postJson('/api/v1/goods-receipts', [
            'received_on' => $day, 'items' => [['product_id' => $product->id, 'quantity' => 4]],
        ])->assertCreated();
    }

    $this->getJson('/api/v1/goods-receipts')->assertOk()
        ->assertJsonPath('data.0.received_on', '2026-12-20')
        ->assertJsonPath('data.0.totals.good', 4)
        ->assertJsonPath('meta.total', 2);
});
