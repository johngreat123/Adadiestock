<?php

use App\Enums\MovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockLedger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function ledgerMove(Product $product, int $qty, MovementType $type = MovementType::GoodsIn): StockMovement
{
    return DB::transaction(function () use ($product, $qty, $type) {
        $ledger = app(StockLedger::class);
        $locked = $ledger->lockFor([$product->id])->first();

        return $ledger->record($locked, $qty, $type, $locked, User::query()->firstOrFail());
    });
}

it('updates the cached balance with every movement', function () {
    $product = Product::factory()->create();

    ledgerMove($product, 10);
    $m = ledgerMove($product, -3, MovementType::Sale);

    expect($product->fresh()->stock_on_hand)->toBe(7)->and($m->balance_after)->toBe(7);
});

it('never lets available stock go negative', function () {
    $product = Product::factory()->create();
    ledgerMove($product, 2);

    expect(fn () => ledgerMove($product, -3, MovementType::Sale))
        ->toThrow(\App\Exceptions\BusinessRuleException::class, 'Not enough stock');
    expect($product->fresh()->stock_on_hand)->toBe(2);
});

it('blocks negative stock at the database level as well', function () {
    $product = Product::factory()->create();

    expect(fn () => DB::table('products')->where('id', $product->id)->update(['stock_on_hand' => -1]))
        ->toThrow(QueryException::class);
});

it('keeps the ledger append-only', function () {
    $product = Product::factory()->create();
    $m = ledgerMove($product, 5);

    expect(fn () => DB::table('stock_movements')->where('id', $m->id)->update(['qty' => 50]))->toThrow(QueryException::class, 'append-only');
    expect(fn () => DB::table('stock_movements')->where('id', $m->id)->delete())->toThrow(QueryException::class, 'append-only');
    expect(fn () => $m->delete())->toThrow(LogicException::class);
});

it('reports products whose cache does not match the ledger', function () {
    $ok = Product::factory()->create();
    $bad = Product::factory()->create();
    ledgerMove($ok, 4);
    ledgerMove($bad, 4);
    DB::table('products')->where('id', $bad->id)->update(['stock_on_hand' => 9]); // simulated corruption

    $this->artisan('shopstock:reconcile-stock')->assertFailed();
    expect(collect(app(StockLedger::class)->mismatches())->pluck('product_id')->all())->toBe([$bad->id]);
});

it('passes reconciliation when everything matches', function () {
    ledgerMove(Product::factory()->create(), 4);

    $this->artisan('shopstock:reconcile-stock')->assertSuccessful();
});
