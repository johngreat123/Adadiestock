<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\GoodsReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Receive goods (docs/phase1-design.md §4): one save, final. The good units
 * (quantity − damaged) of each line enter stock in the same transaction.
 */
class GoodsReceiptService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly DocumentNumber $numbers,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{received_on: string, notes?: string|null,
     *   items: list<array{product_id: int, quantity: int, damaged?: int}>}  $data
     */
    public function receive(User $actor, array $data): GoodsReceipt
    {
        return DB::transaction(function () use ($actor, $data) {
            $lines = $data['items'];
            $products = $this->ledger->lockFor(array_column($lines, 'product_id'));

            $errors = [];
            foreach ($lines as $i => $line) {
                $product = $products->get($line['product_id']);
                if ($product === null) {
                    $errors["items.{$i}.product_id"] = ['This product does not exist.'];
                } elseif ($product->isArchived()) {
                    $errors["items.{$i}.product_id"] = ["{$product->name} is archived. Restore it first."];
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some items cannot be added to stock.', 'VALIDATION_FAILED', 422, $errors);
            }

            $receipt = new GoodsReceipt([
                'received_on' => $data['received_on'],
                'notes' => $data['notes'] ?? null,
            ]);
            $receipt->reference = $this->numbers->goodsReceipt();
            $receipt->received_by = $actor->id;
            $receipt->save();

            $summary = [];
            foreach ($lines as $line) {
                $item = $receipt->items()->create([
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'damaged' => $line['damaged'] ?? 0,
                ]);
                $good = $item->goodQty();
                if ($good > 0) {
                    $this->ledger->record($products[$item->product_id], $good, MovementType::GoodsIn, $item, $actor, $receipt->reference);
                }
                $summary[] = ['product_id' => $item->product_id, 'quantity' => $item->quantity, 'damaged' => $item->damaged];
            }

            $pieces = array_sum(array_map(fn ($l) => $l['quantity'] - $l['damaged'], $summary));
            app(Notifier::class)->send('stock.added', 'Stock added', "{$actor->name} added {$pieces} piece".($pieces === 1 ? '' : 's').' ('.count($summary).' product'.(count($summary) === 1 ? '' : 's').", {$receipt->reference}).", "/receive/{$receipt->id}", [\App\Enums\Role::Seller], except: $actor);

            $this->logger->log('goods.received', $receipt, new: [
                'reference' => $receipt->reference, 'items' => $summary,
            ], actor: $actor);

            return $receipt;
        });
    }
}
