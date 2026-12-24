<?php

use App\Enums\Role;
use App\Models\Product;

/** The owner's example: 100 curtains; a mall takes 50 and pays in parts. */
function curtains(int $qty = 100): Product
{
    $product = Product::factory()->create(['name' => 'Curtain', 'selling_price' => '20.00', 'units_per_box' => 1, 'box_price' => null]);
    test()->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $product->id, 'quantity' => $qty]]])->assertCreated();

    return $product->fresh();
}

beforeEach(fn () => actingAsRole(Role::Seller));

it('takes the goods out of stock and records the first payment and balance', function () {
    $curtain = curtains();
    $lease = $this->postJson('/api/v1/leases', [
        'customer_name' => 'Accra Mall', 'customer_phone' => '024 555 0000',
        'items' => [['product_id' => $curtain->id, 'qty' => 50]], 'deposit' => '300',
        'next_due_date' => now()->addWeek()->toDateString(), 'next_due_amount' => '400',
    ])->assertCreated()
        ->assertJsonPath('data.total', '1000.00')
        ->assertJsonPath('data.paid', '300.00')
        ->assertJsonPath('data.balance', '700.00')
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.next_due_amount', '400.00')
        ->assertJsonPath('data.customer_phone', '0245550000')
        ->json('data');

    expect($curtain->fresh()->stock_on_hand)->toBe(50);
    $row = collect($this->getJson('/api/v1/reports/stock')->json('data.products'))->firstWhere('id', $curtain->id);
    expect($row['leased_qty'])->toBe(50)->and($row['received_qty'])->toBe(100)
        ->and(app(\App\Services\StockLedger::class)->mismatches())->toBeEmpty();

    // Next week: collects part, then the rest; each payment tops up what was paid.
    $this->postJson("/api/v1/leases/{$lease['id']}/payments", ['amount' => '400'])
        ->assertOk()->assertJsonPath('data.paid', '700.00')->assertJsonPath('data.balance', '300.00')->assertJsonPath('data.next_due_date', null);
    $this->postJson("/api/v1/leases/{$lease['id']}/payments", ['amount' => '300'])
        ->assertOk()->assertJsonPath('data.balance', '0.00')->assertJsonPath('data.status', 'paid')
        ->assertJsonCount(3, 'data.payments');

    expectApiError($this->postJson("/api/v1/leases/{$lease['id']}/payments", ['amount' => '1']), 422, 'LEASE_PAID');
});

it('never takes more money than is owed', function () {
    $curtain = curtains();
    expectApiError($this->postJson('/api/v1/leases', ['customer_name' => 'Mall', 'items' => [['product_id' => $curtain->id, 'qty' => 10]], 'deposit' => '200.01']), 422, 'AMOUNT_TOO_HIGH');
    expect($curtain->fresh()->stock_on_hand)->toBe(100); // nothing happened

    $id = $this->postJson('/api/v1/leases', ['customer_name' => 'Mall', 'items' => [['product_id' => $curtain->id, 'qty' => 10]], 'deposit' => '50'])->assertCreated()->json('data.id');
    expectApiError($this->postJson("/api/v1/leases/{$id}/payments", ['amount' => '150.01']), 422, 'AMOUNT_TOO_HIGH');
    $this->postJson("/api/v1/leases/{$id}/payments", ['amount' => '-5'])->assertStatus(422);
    $this->postJson("/api/v1/leases/{$id}/payments", ['amount' => '0'])->assertStatus(422);
    $this->postJson("/api/v1/leases/{$id}/payments", ['amount' => '1.234'])->assertStatus(422);
    expectApiError($this->putJson("/api/v1/leases/{$id}/schedule", ['next_due_date' => now()->addDays(3)->toDateString(), 'next_due_amount' => '151']), 422, 'AMOUNT_TOO_HIGH');
    $this->putJson("/api/v1/leases/{$id}/schedule", ['next_due_date' => now()->subDay()->toDateString()])->assertStatus(422);
    $this->putJson("/api/v1/leases/{$id}/schedule", ['next_due_date' => now()->addDays(3)->toDateString()])
        ->assertOk()->assertJsonPath('data.next_due_amount', '150.00'); // whole balance by default
});

it('cannot lease more than is in stock', function () {
    $curtain = curtains(5);
    expectApiError($this->postJson('/api/v1/leases', ['customer_name' => 'Mall', 'items' => [['product_id' => $curtain->id, 'qty' => 6]]]), 422, 'STOCK_INSUFFICIENT');
});

it('lists open leases with what is owed and what is due', function () {
    $curtain = curtains();
    $this->postJson('/api/v1/leases', ['customer_name' => 'Accra Mall', 'items' => [['product_id' => $curtain->id, 'qty' => 5]], 'deposit' => '20', 'next_due_date' => now()->toDateString()])->assertCreated();
    $this->getJson('/api/v1/leases?status=open')->assertOk()
        ->assertJsonPath('data.totals.open', 1)->assertJsonPath('data.totals.owed', '80.00')->assertJsonPath('data.totals.due_now', 1)
        ->assertJsonPath('data.leases.0.due', 'today');
});

it('always tallies: received − sold − leased ± damaged/counted = remaining', function () {
    $curtain = curtains(100);
    $sale = $this->postJson('/api/v1/sales', ['idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'payment_method' => 'cash', 'items' => [['product_id' => $curtain->id, 'qty' => 20]]])->assertCreated()->json('data');
    $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'Wrong colour', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 3]]])->assertOk();
    $this->postJson("/api/v1/sales/{$sale['id']}/returns", ['reason' => 'Torn one', 'items' => [['sale_item_id' => $sale['items'][0]['id'], 'qty' => 1, 'restock' => false]]])->assertOk();
    $this->postJson('/api/v1/leases', ['customer_name' => 'Accra Mall', 'items' => [['product_id' => $curtain->id, 'qty' => 50]], 'deposit' => '100'])->assertCreated();
    $this->postJson('/api/v1/stock-adjustments', ['product_id' => $curtain->id, 'type' => 'damage', 'qty' => 2, 'reason' => 'Rain'])->assertCreated();

    $row = collect($this->getJson('/api/v1/reports/stock')->json('data.products'))->firstWhere('id', $curtain->id);
    // 100 in; 20 sold, 4 back (one of them damaged) = 16 sold; 50 leased; 1 + 2 damaged.
    expect($row)->toMatchArray(['received_qty' => 100, 'sold_qty' => 16, 'leased_qty' => 50, 'other_qty' => -3, 'stock_on_hand' => 31, 'tally_ok' => true])
        ->and($row['received_qty'] - $row['sold_qty'] - $row['leased_qty'] + $row['other_qty'])->toBe($row['stock_on_hand'])
        ->and($this->getJson('/api/v1/reports/stock')->json('data.totals.tally_ok'))->toBeTrue();
});
