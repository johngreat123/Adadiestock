<?php

use App\Enums\Role;
use App\Models\Product;
use App\Services\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Acceptance #14: Received / Sold / Damaged / Available reconcile for every
| product, computed independently from goods_receipt_items, sale_items and
| the stock ledger.
*/
it('reconciles received, sold and available for every product', function () {
    actingAsRole(Role::Seller);
    $products = Product::factory()->count(4)->create();

    // Receive goods across two receipts, with some damage.
    foreach ([[10, 1], [6, 0]] as [$qty, $damaged]) {
        foreach ($products as $p) {
            $this->postJson('/api/v1/goods-receipts', [
                'items' => [['product_id' => $p->id, 'quantity' => $qty, 'damaged' => $damaged]],
            ])->assertCreated();
        }
    }
    // Sell varying amounts, including one failed (oversell) attempt.
    foreach ($products as $i => $p) {
        $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash',
            'items' => [['product_id' => $p->id, 'qty' => $i + 1]]])->assertCreated();
    }
    $this->postJson('/api/v1/sales', ['idempotency_key' => (string) Str::uuid(), 'payment_method' => 'cash',
        'items' => [['product_id' => $products[0]->id, 'qty' => 999]]])->assertStatus(422);

    foreach ($products->fresh() as $p) {
        $received = (int) DB::table('goods_receipt_items')->where('product_id', $p->id)->sum(DB::raw('quantity - damaged'));
        $damaged = (int) DB::table('goods_receipt_items')->where('product_id', $p->id)->sum('damaged');
        $sold = (int) DB::table('sale_items')->where('product_id', $p->id)->sum(DB::raw('qty - returned_qty'));
        $ledger = (int) DB::table('stock_movements')->where('product_id', $p->id)->sum('qty');
        $lastBalance = (int) DB::table('stock_movements')->where('product_id', $p->id)->orderByDesc('id')->value('balance_after');

        expect($received)->toBe(15)
            ->and($damaged)->toBe(1)
            ->and($p->stock_on_hand)->toBe($received - $sold)      // invariant A
            ->and($p->stock_on_hand)->toBe($ledger)                 // invariant B
            ->and($lastBalance)->toBe($ledger)
            ->and((int) DB::table('stock_movements')->where('product_id', $p->id)->where('type', 'goods_in')->sum('qty'))->toBe($received); // C
    }
    expect(app(StockLedger::class)->mismatches())->toBe([]);
});
