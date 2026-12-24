<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\Pricing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Create a sale (docs/phase1-design.md §5).
 *
 * - Products are locked FOR UPDATE in ascending id order, so two tills can
 *   never sell the same last unit.
 * - Prices come from the database; the client sends only product + qty.
 * - The client's idempotency_key makes retries (e.g. offline sync) safe:
 *   the same key always returns the same single sale.
 */
class SaleService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly DocumentNumber $numbers,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{idempotency_key: string, payment_method: string, momo_ref?: string|null,
     *   items: list<array{product_id: int, qty: int}>}  $data
     * @return array{sale: Sale, replayed: bool}
     */
    public function create(User $seller, array $data): array
    {
        $existing = Sale::query()->where('idempotency_key', $data['idempotency_key'])->first();
        if ($existing) {
            return ['sale' => $existing, 'replayed' => true];
        }

        try {
            return ['sale' => DB::transaction(fn () => $this->createInTransaction($seller, $data)), 'replayed' => false];
        } catch (UniqueConstraintViolationException $e) {
            // Two retries of the same sale raced; the other one won.
            $winner = Sale::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($winner) {
                return ['sale' => $winner, 'replayed' => true];
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createInTransaction(User $seller, array $data): Sale
    {
        // Merge duplicate lines of the same product.
        $wanted = [];
        foreach ($data['items'] as $line) {
            $wanted[(int) $line['product_id']] = ($wanted[(int) $line['product_id']] ?? 0) + (int) $line['qty'];
        }

        $products = $this->ledger->lockFor(array_keys($wanted));

        $errors = [];
        foreach ($wanted as $productId => $qty) {
            $product = $products->get($productId);
            if ($product === null || ! $product->is_active || $product->isArchived()) {
                $errors["product_{$productId}"] = ['This product is not available for sale.'];
            } elseif ($product->stock_on_hand < $qty) {
                $errors["product_{$productId}"] = ["Only {$product->stock_on_hand} {$product->name} left in stock."];
            }
        }
        if ($errors !== []) {
            throw new BusinessRuleException('Some items do not have enough stock.', 'STOCK_INSUFFICIENT', 422, $errors);
        }

        $total = '0.00';
        $lines = [];
        foreach ($wanted as $productId => $qty) {
            $product = $products[$productId];
            // Full boxes at the box price (if set), loose pieces at the piece price.
            $lineTotal = Pricing::lineTotal((string) $product->selling_price, $product->box_price !== null ? (string) $product->box_price : null, $product->units_per_box, $qty);
            $total = bcadd($total, $lineTotal, 2);
            $lines[] = [$product, $qty, $lineTotal];
        }

        $sale = new Sale;
        $sale->forceFill([
            'number' => $this->numbers->receipt(),
            'idempotency_key' => $data['idempotency_key'],
            'sold_by' => $seller->id,
            'customer_name' => \App\Support\Customers::name($data['customer_name'] ?? null),
            'customer_phone' => \App\Support\Customers::phone($data['customer_phone'] ?? null),
            'payment_method' => PaymentMethod::from($data['payment_method'] ?? PaymentMethod::Cash->value),
            'momo_ref' => $data['momo_ref'] ?? null,
            'subtotal' => $total,
            'total' => $total,
            'status' => 'completed',
            'sold_at' => isset($data['sold_at']) ? \Illuminate\Support\Carbon::parse($data['sold_at'])->setTimezone(config('app.timezone')) : now(),
        ])->save();

        $levels = [];
        foreach ($lines as [$product, $qty, $lineTotal]) {
            $levels[] = [$product, (int) $product->stock_on_hand, (int) $product->stock_on_hand - $qty];
            $item = new SaleItem;
            $item->forceFill([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'qty' => $qty,
                'units_per_box' => max(1, $product->units_per_box),
                'unit_price' => $product->selling_price,
                'box_price' => $product->box_price,
                'unit_cost' => $product->cost_price,
                'line_total' => $lineTotal,
            ])->save();

            $this->ledger->record($product, -$qty, MovementType::Sale, $item, $seller, $sale->number);
        }

        $this->logger->log('sale.created', $sale, new: [
            'number' => $sale->number, 'total' => $total, 'payment_method' => $data['payment_method'] ?? PaymentMethod::Cash->value,
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'qty' => $l[1]], $lines),
        ], actor: $seller);

        $notify = app(Notifier::class);
        foreach ($levels as [$product, $before, $after]) {
            $notify->stockLevel($product, $before, $after);
        }
        $count = array_sum(array_map(fn ($l) => $l[1], $lines));
        $notify->send('sale.created', "New sale {$sale->number}", "{$seller->name} sold {$count} item".($count === 1 ? '' : 's').' for GHS '.number_format((float) $total, 2).'.', "/sales/{$sale->id}", [Role::Seller], except: $seller);

        return $sale;
    }
}
