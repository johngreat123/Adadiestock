<?php

use App\Enums\Role;
use App\Models\Product;
use Illuminate\Support\Str;

it('summarises sales, stock status, last receipt and high demand', function () {
    actingAsRole(Role::Seller);
    $hot = Product::factory()->create(['name' => 'Hot item', 'selling_price' => '10.00', 'reorder_level' => 2]);
    $slow = Product::factory()->create(['reorder_level' => 2]);
    $this->postJson('/api/v1/goods-receipts', ['items' => [
        ['product_id' => $hot->id, 'quantity' => 13, 'damaged' => 1],
        ['product_id' => $slow->id, 'quantity' => 5],
    ]])->assertCreated();
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash',
        'items' => [['product_id' => $hot->id, 'qty' => 11]]])->assertCreated();

    $data = $this->getJson('/api/v1/dashboard')->assertOk()->json('data');

    expect($data['sales']['today_total'])->toBe('110.00')
        ->and($data['sales']['today_count'])->toBe(1)
        ->and($data['sales']['last_7_days'])->toHaveCount(7)
        ->and($data['stock'])->toMatchArray(['total_units' => 6, 'in_stock' => 1, 'low_stock' => 1, 'out_of_stock' => 0, 'damaged_units' => 1])
        ->and($data['last_receipt']['units'])->toBe(18)
        ->and(collect($data['high_demand'])->pluck('name')->all())->toBe(['Hot item']);
});

