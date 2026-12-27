<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\CurrentShop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The only way stock changes.
 *
 * Each call appends one stock_movements row and updates the cached
 * products.stock_on_hand in the same transaction. Callers must:
 *   1. already be inside DB::transaction(), and
 *   2. have locked the product rows with lockFor() (ascending id order),
 * so concurrent sales and receipts queue up instead of overselling.
 */
class StockLedger
{
    /**
     * Lock products FOR UPDATE in ascending id order (prevents deadlocks
     * when two transactions touch overlapping products).
     *
     * @param  list<int>  $productIds
     * @return Collection<int, Product> keyed by id
     */
    public function lockFor(array $productIds): Collection
    {
        $this->assertInTransaction();
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        sort($ids);

        return Product::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * @param  Product  $product  a row locked by lockFor()
     * @param  Model  $source  the record that caused the movement (receipt line, sale line …)
     */
    public function record(Product $product, int $qty, MovementType $type, Model $source, User $user, ?string $note = null): StockMovement
    {
        $this->assertInTransaction();
        if ($qty === 0) {
            throw new LogicException('A stock movement cannot be zero.');
        }

        $balance = $product->stock_on_hand + $qty;
        if ($balance < 0) {
            throw new BusinessRuleException(
                "Not enough stock of {$product->name}: {$product->stock_on_hand} available.",
                'STOCK_INSUFFICIENT',
                422,
                ["product_{$product->id}" => ["Only {$product->stock_on_hand} available."]],
            );
        }

        $movement = new StockMovement;
        $movement->forceFill([
            'product_id' => $product->id,
            'qty' => $qty,
            'type' => $type,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'balance_after' => $balance,
            'user_id' => $user->id,
            'note' => $note !== null ? mb_substr($note, 0, 255) : null,
            'created_at' => now(),
        ])->save();

        $product->forceFill(['stock_on_hand' => $balance])->saveQuietly();

        return $movement;
    }

    /**
     * Products whose cached balance differs from the ledger.
     *
     * @return list<array{product_id: int, name: string, cached: int, ledger: int}>
     */
    public function mismatches(): array
    {
        return CurrentShop::scope(DB::table('products as p'), 'p.shop_id')
            ->leftJoinSub(
                CurrentShop::scope(DB::table('stock_movements'), 'stock_movements.shop_id')->selectRaw('product_id, SUM(qty) AS total')->groupBy('product_id'),
                'm', 'm.product_id', '=', 'p.id',
            )
            ->whereRaw('p.stock_on_hand <> COALESCE(m.total, 0)')
            ->orderBy('p.id')
            ->get(['p.id', 'p.name', 'p.stock_on_hand', DB::raw('COALESCE(m.total, 0) AS ledger')])
            ->map(fn ($r) => ['product_id' => (int) $r->id, 'name' => $r->name, 'cached' => (int) $r->stock_on_hand, 'ledger' => (int) $r->ledger])
            ->all();
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Stock changes must run inside a database transaction.');
        }
    }
}
