<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Return items from a sale.
 *
 * - restock = true: the unit goes back on the shelf (+qty "return" movement).
 * - restock = false (customer brought back a damaged item): it counts as
 *   returned (no longer sold) AND as damaged in the shop, so two movements:
 *   +qty "return" then −qty "damage". Stock is unchanged, the figures stay
 *   honest and the reconciliation identity still holds.
 */
class SaleReturnService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  list<array{sale_item_id: int, qty: int, restock?: bool}>  $lines
     * @return array{sale: Sale, refund: string}
     */
    public function return(User $actor, Sale $sale, array $lines, string $reason): array
    {
        return DB::transaction(function () use ($actor, $sale, $lines, $reason) {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $items = SaleItem::query()->where('sale_id', $sale->id)->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            foreach ($lines as $i => $line) {
                $item = $items->get($line['sale_item_id']);
                if ($item === null) {
                    $errors["items.{$i}.sale_item_id"] = ['This item is not part of the sale.'];
                } elseif ($line['qty'] > $item->qty - $item->returned_qty) {
                    $left = $item->qty - $item->returned_qty;
                    $errors["items.{$i}.qty"] = ["Only {$left} can still be returned."];
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some items cannot be returned.', 'VALIDATION_FAILED', 422, $errors);
            }

            $products = $this->ledger->lockFor($items->only(array_column($lines, 'sale_item_id'))->pluck('product_id')->all());
            $refund = '0.00';
            $summary = [];

            foreach ($lines as $line) {
                /** @var SaleItem $item */
                $item = $items[$line['sale_item_id']];
                $restock = filter_var($line['restock'] ?? true, FILTER_VALIDATE_BOOLEAN);
                $product = $products[$item->product_id];

                $source = new SaleReturn;
                $source->forceFill([
                    'sale_id' => $sale->id, 'sale_item_id' => $item->id, 'qty' => $line['qty'],
                    'reason' => $reason, 'restock' => $restock, 'created_by' => $actor->id, 'created_at' => now(),
                ])->save();

                $this->ledger->record($product, $line['qty'], MovementType::Return, $source, $actor, "{$sale->number} return");
                if (! $restock) {
                    $this->ledger->record($product, -$line['qty'], MovementType::Damage, $source, $actor, "{$sale->number} returned damaged");
                }

                // Refund what was actually paid for these pieces: a share of the line
                // total (box pricing makes pieces cost less than the piece price).
                // The last return of a line refunds exactly what is left, so the
                // refunds always add up to the line total.
                $newReturned = $item->returned_qty + $line['qty'];
                $lineRefund = $newReturned === $item->qty
                    ? bcsub((string) $item->line_total, (string) $item->returned_amount, 2)
                    : \App\Support\Pricing::round2(bcdiv(bcmul((string) $item->line_total, (string) $line['qty'], 6), (string) $item->qty, 6));
                $item->forceFill([
                    'returned_qty' => $newReturned,
                    'returned_amount' => bcadd((string) $item->returned_amount, $lineRefund, 2),
                ])->save();
                $refund = bcadd($refund, $lineRefund, 2);
                $summary[] = ['product_id' => $item->product_id, 'qty' => $line['qty'], 'restock' => $restock];
            }

            $fresh = $items->map(fn (SaleItem $i) => $i->fresh());
            $allReturned = $fresh->every(fn (SaleItem $i) => $i->returned_qty === $i->qty);
            $sale->forceFill(['status' => $allReturned ? 'returned' : 'partially_returned'])->save();

            $this->logger->log('sale.returned', $sale, new: ['reason' => $reason, 'refund' => $refund, 'items' => $summary], actor: $actor);

            return ['sale' => $sale, 'refund' => $refund];
        });
    }
}
