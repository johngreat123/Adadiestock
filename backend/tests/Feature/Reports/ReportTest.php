<?php

use App\Enums\Role;
use App\Models\Product;
use Illuminate\Support\Str;

function reportShop(): Product
{
    actingAsRole(Role::Seller);
    $p = Product::factory()->create(['selling_price' => '10.00', 'cost_price' => '6.00', 'units_per_box' => 12, 'reorder_level' => 2]);
    test()->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $p->id, 'quantity' => 30]]])->assertCreated();
    $sale = test()->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'momo', 'momo_ref' => 'MP1',
        'items' => [['product_id' => $p->id, 'qty' => 5]]])->json('data');
    test()->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'Changed mind', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 1]]])->assertOk();

    return $p;
}

it('reports sales totals net of returns, with profit for the owner', function () {
    reportShop();

    $data = $this->getJson('/api/v1/reports/sales')->assertOk()->json('data');

    expect($data['totals'])->toMatchArray([
        'net_sales' => '40.00', 'sales_count' => 1, 'units' => 4, 'average_sale' => '40.00',
        'returns_value' => '10.00', 'returned_units' => 1, 'profit' => '16.00',
    ])
        ->and($data['daily'])->toHaveCount(30)
        ->and(end($data['daily'])['total'])->toBe('40.00')
        ->and($data['by_payment'][0])->toMatchArray(['method' => 'momo', 'total' => '40.00'])
        ->and($data['top_products'][0]['units'])->toBe(4);
});

it('lists stock in pieces and boxes with stock value', function () {
    reportShop();

    $data = $this->getJson('/api/v1/reports/stock')->assertOk()->json('data');

    expect($data['totals'])->toMatchArray(['products' => 1, 'units' => 26, 'retail_value' => '260.00', 'cost_value' => '156.00'])
        ->and($data['products'][0])->toMatchArray(['stock_on_hand' => 26, 'boxes' => 2, 'loose' => 2]);
});

it('adds stock with only products and quantities', function () {
    actingAsRole(Role::Seller);
    $p = Product::factory()->create();

    $this->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $p->id, 'quantity' => 12]]])
        ->assertCreated()->assertJsonMissingPath('data.sender');
    expect($p->fresh()->stock_on_hand)->toBe(12);
});

it('leaves buying prices out of the PDF sent to the supplier', function () {
    actingAsRole(\App\Enums\Role::Seller);
    \App\Models\Product::factory()->create(['cost_price' => '7.00']);

    $own = $this->get('/api/v1/reports/stock/pdf')->assertOk();
    $sent = $this->get('/api/v1/reports/stock/pdf?share=1')->assertOk();
    expect(strlen($sent->getContent()))->toBeLessThan(strlen($own->getContent()));
});
