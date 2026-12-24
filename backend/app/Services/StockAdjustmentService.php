<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stock corrections: in-shop damage, stock-count differences, found items.
 *
 * Every adjustment applies immediately and writes one ledger movement
 * ("damage" for damage, otherwise "adjustment"); stock can never go below
 * zero. The reason is mandatory and kept in the audit log.
 */
class StockAdjustmentService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{product_id: int, type: string, qty: int, reason: string}  $data  qty is signed
     */
    public function create(User $actor, array $data): StockAdjustment
    {
        return DB::transaction(function () use ($actor, $data) {
            $adjustment = new StockAdjustment;
            $adjustment->forceFill([
                'product_id' => $data['product_id'],
                'type' => $data['type'],
                'qty' => $data['qty'],
                'reason' => $data['reason'],
                'created_by' => $actor->id,
            ])->save();

            return $this->apply($actor, $adjustment);
        });
    }

    /**
     * Stock count: for every counted product that differs from the system,
     * create an applied count_correction adjustment.
     *
     * @param  list<array{product_id: int, counted: int}>  $lines
     * @return list<StockAdjustment>
     */
    public function stockCount(User $owner, array $lines, string $reason): array
    {
        return DB::transaction(function () use ($owner, $lines, $reason) {
            $products = $this->ledger->lockFor(array_column($lines, 'product_id'));
            $made = [];
            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                if ($product === null) {
                    continue;
                }
                $diff = $line['counted'] - $product->stock_on_hand;
                if ($diff === 0) {
                    continue;
                }
                $made[] = $this->create($owner, [
                    'product_id' => $product->id, 'type' => 'count_correction', 'qty' => $diff,
                    'reason' => "Stock count: {$reason} (system {$product->stock_on_hand}, counted {$line['counted']})",
                ]);
            }
            $this->logger->log('stock.counted', new: ['lines' => count($lines), 'corrections' => count($made), 'reason' => $reason], actor: $owner);

            return $made;
        });
    }

    private function apply(User $actor, StockAdjustment $adjustment): StockAdjustment
    {
        /** @var Product $product */
        $product = $this->ledger->lockFor([$adjustment->product_id])->first();
        $type = $adjustment->type === 'damage' ? MovementType::Damage : MovementType::Adjustment;

        $this->ledger->record($product, $adjustment->qty, $type, $adjustment, $actor, mb_substr($adjustment->reason, 0, 255));

        $this->logger->log('stock.adjustment_applied', $adjustment, new: [
            'product_id' => $adjustment->product_id, 'type' => $adjustment->type, 'qty' => $adjustment->qty, 'reason' => $adjustment->reason, 'balance' => $product->stock_on_hand,
        ], actor: $actor);

        return $adjustment;
    }
}
