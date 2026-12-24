<?php

use App\Enums\Role;
use App\Models\Category;
use App\Support\Pricing;
use Illuminate\Support\Str;

/** The user's example: deodorant, 6 boxes × 10 pieces. */
function deodorant(array $extra = []): int
{
    actingAsRole(Role::Seller);

    return test()->postJson('/api/v1/products', array_merge([
        'name' => 'Sure Deodorant', 'category_id' => Category::factory()->create()->id,
        'units_per_box' => 10, 'selling_price' => '5.00', 'box_price' => '45.00', 'opening_stock' => 60,
    ], $extra))->assertCreated()->json('data.id');
}

function sellPieces(int $id, int $qty): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash', 'items' => [['product_id' => $id, 'qty' => $qty]]]);
}

it('prices full boxes at the box price and loose pieces at the piece price', function () {
    expect(Pricing::lineTotal('5.00', '45.00', 10, 15))->toBe('70.00')   // 1 box + 5 pieces
        ->and(Pricing::lineTotal('5.00', '45.00', 10, 10))->toBe('45.00') // exactly one box
        ->and(Pricing::lineTotal('5.00', '45.00', 10, 7))->toBe('35.00')  // pieces only
        ->and(Pricing::lineTotal('5.00', null, 10, 15))->toBe('75.00');   // no box price: sum of pieces
});

it('sells 1 box + 5 pieces from 6 boxes, leaving 4 boxes + 5 pieces', function () {
    $id = deodorant();

    $sale = sellPieces($id, 15)->assertCreated();

    $sale->assertJsonPath('data.total', '70.00')
        ->assertJsonPath('data.items.0.boxes', 1)
        ->assertJsonPath('data.items.0.loose', 5);
    $this->getJson("/api/v1/products/{$id}")->assertJsonPath('data.stock_on_hand', 45);
});

it('shows each product with boxes, prices, stock value and sold figures', function () {
    $id = deodorant(['cost_price' => '3.00']);
    sellPieces($id, 15)->assertCreated();

    $row = collect($this->getJson('/api/v1/reports/stock')->json('data.products'))->firstWhere('id', $id);

    expect($row)->toMatchArray([
        'stock_on_hand' => 45, 'boxes' => 4, 'loose' => 5,
        'selling_price' => '5.00', 'box_price' => '45.00',
        'retail_value' => '205.00',                       // 4 × 45 + 5 × 5
        'sold_qty' => 15, 'sold_boxes' => 1, 'sold_loose' => 5, 'sold_value' => '70.00',
    ]);
});

it('refunds returns at what was actually paid, adding up to the line total', function () {
    $id = deodorant();
    $sale = sellPieces($id, 10)->json('data'); // one box for 45.00

    $first = $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'Two leaked', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 3]]])->json('meta.refund');
    $rest = $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'Rest back', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 7]]])->json('meta.refund');

    expect($first)->toBe('13.50')->and(bcadd($first, $rest, 2))->toBe('45.00');
    expect($this->getJson('/api/v1/reports/sales')->json('data.totals.net_sales'))->toBe('0.00');
});

it('takes a box from the boxes and pieces from the loose pieces first', function () {
    $id = deodorant();                       // 6 boxes × 10
    $left = fn () => collect($this->getJson('/api/v1/reports/stock')->json('data.products'))->firstWhere('id', $id);

    sellPieces($id, 15)->assertCreated();    // 1 box + 5 pieces → 4 boxes + 5 loose
    expect($left())->toMatchArray(['boxes' => 4, 'loose' => 5]);

    sellPieces($id, 10)->assertCreated();    // one box: the 5 loose stay
    expect($left())->toMatchArray(['boxes' => 3, 'loose' => 5]);

    sellPieces($id, 3)->assertCreated();     // pieces come off the loose ones; boxes untouched
    expect($left())->toMatchArray(['boxes' => 3, 'loose' => 2]);

    sellPieces($id, 4)->assertCreated();     // only 2 loose: one box is opened for the other 2
    expect($left())->toMatchArray(['boxes' => 2, 'loose' => 8, 'stock_on_hand' => 28]);
});
