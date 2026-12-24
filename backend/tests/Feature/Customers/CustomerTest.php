<?php

use App\Enums\Role;
use App\Models\Product;
use Illuminate\Support\Str;

function soapStock(int $qty = 50): Product
{
    $p = Product::factory()->create(['name' => 'Soap', 'selling_price' => '10.00', 'units_per_box' => 1, 'box_price' => null]);
    test()->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $p->id, 'quantity' => $qty]]])->assertCreated();

    return $p->fresh();
}

function sellTo(Product $p, int $qty, array $extra = [])
{
    return test()->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $p->id, 'qty' => $qty]]] + $extra);
}

beforeEach(fn () => actingAsRole(Role::Seller));

it('records who bought, and still sells without a customer', function () {
    $p = soapStock();
    sellTo($p, 2, ['customer_name' => '  Akosua   Boateng ', 'customer_phone' => '+233 24 411 1222'])->assertCreated()
        ->assertJsonPath('data.customer_name', 'Akosua Boateng')->assertJsonPath('data.customer_phone', '0244111222');
    sellTo($p, 1)->assertCreated()->assertJsonPath('data.customer_name', null);
    sellTo($p, 1, ['customer_phone' => 'call me'])->assertStatus(422);
});

it('groups one customer across phone formats, sales and credit sales', function () {
    $p = soapStock();
    sellTo($p, 2, ['customer_name' => 'Akosua', 'customer_phone' => '0244111222'])->assertCreated();   // 20.00
    sellTo($p, 3, ['customer_name' => 'Akosua B.', 'customer_phone' => '233244111222'])->assertCreated(); // 30.00
    sellTo($p, 1, ['customer_name' => 'Kwame'])->assertCreated();                                      // no phone: by name
    $this->postJson('/api/v1/leases', ['customer_name' => 'Akosua Boateng', 'customer_phone' => '024 411 1222',
        'items' => [['product_id' => $p->id, 'qty' => 10]], 'deposit' => '40'])->assertCreated();       // 100, owes 60

    $list = collect($this->getJson('/api/v1/customers')->assertOk()->assertJsonPath('meta.owed', '60.00')->json('data'))->keyBy('key');
    expect($list)->toHaveCount(2);
    $a = $list['p:0244111222'];
    expect($a['sales_count'])->toBe(2)->and($a['sales_total'])->toBe('50.00')
        ->and($a['credit_count'])->toBe(1)->and($a['owed'])->toBe('60.00')
        ->and($a['name'])->toBe('Akosua Boateng'); // the newest name
    expect($list['n:kwame']['sales_total'])->toBe('10.00');

    // Search by name or by any phone format.
    expect($this->getJson('/api/v1/customers?q=kwa')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/v1/customers?q=%2B233244111222')->json('data.0.key'))->toBe('p:0244111222');

    $h = $this->getJson('/api/v1/customers/history?key=p:0244111222')->assertOk();
    expect($h->json('sales'))->toBeNull(); // payload is under data
    $h->assertJsonCount(2, 'data.sales')->assertJsonCount(1, 'data.credit')
        ->assertJsonPath('data.owed', '60.00')->assertJsonPath('data.sales.0.items.0.name', 'Soap');
    $this->getJson('/api/v1/customers/history?key=p:0000000000')->assertNotFound();
});

it('lets the developer look but not sell', function () {
    $p = soapStock();
    sellTo($p, 1, ['customer_name' => 'Ama'])->assertCreated();
    actingAsRole(Role::Developer);
    $this->getJson('/api/v1/customers')->assertOk()->assertJsonCount(1, 'data');
    sellTo($p, 1, ['customer_name' => 'Ama'])->assertForbidden();
});
