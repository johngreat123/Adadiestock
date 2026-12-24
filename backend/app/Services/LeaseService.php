<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Lease;
use App\Models\LeaseItem;
use App\Models\LeasePayment;
use App\Models\User;
use App\Support\Pricing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Credit sales (called leases in the code): a customer or company takes goods
 * now and pays in parts.
 *
 * - The goods leave stock at once (ledger: sale movement from the lease).
 * - The price is worked out like a sale: full boxes at the box price,
 *   loose pieces at the piece price.
 * - The first payment (deposit) and every later payment can never be more
 *   than what is still owed; when the balance reaches 0 the lease is paid.
 * - A next payment (date + amount) can be planned, as the customer asks.
 */
class LeaseService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly DocumentNumber $numbers,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{customer_name: string, customer_phone?: string|null, note?: string|null, items: list<array{product_id: int, qty: int}>, deposit?: string|null, next_due_date?: string|null, next_due_amount?: string|null}  $data
     */
    public function create(User $by, array $data): Lease
    {
        $lease = DB::transaction(function () use ($by, $data) {
            $wanted = [];
            foreach ($data['items'] as $line) {
                $wanted[(int) $line['product_id']] = ($wanted[(int) $line['product_id']] ?? 0) + (int) $line['qty'];
            }
            $products = $this->ledger->lockFor(array_keys($wanted));

            $errors = [];
            foreach ($wanted as $id => $qty) {
                $p = $products->get($id);
                if ($p === null || ! $p->is_active || $p->isArchived()) {
                    $errors["product_{$id}"] = ['This product is not available.'];
                } elseif ($p->stock_on_hand < $qty) {
                    $errors["product_{$id}"] = ["Only {$p->stock_on_hand} {$p->name} left in stock."];
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some items do not have enough stock.', 'STOCK_INSUFFICIENT', 422, $errors);
            }

            $total = '0.00';
            $lines = [];
            foreach ($wanted as $id => $qty) {
                $p = $products[$id];
                $lineTotal = Pricing::lineTotal((string) $p->selling_price, $p->box_price !== null ? (string) $p->box_price : null, $p->units_per_box, $qty);
                $total = bcadd($total, $lineTotal, 2);
                $lines[] = [$p, $qty, $lineTotal];
            }

            $deposit = $this->money($data['deposit'] ?? '0');
            $this->assertWithin($deposit, $total, 'deposit');
            $this->assertPlan($data['next_due_amount'] ?? null, bcsub($total, $deposit, 2), $data['next_due_date'] ?? null);

            $lease = new Lease;
            $lease->forceFill([
                'number' => $this->numbers->lease(),
                'customer_name' => trim($data['customer_name']),
                'customer_phone' => \App\Support\Phone::normalize($data['customer_phone'] ?? null) ?? (filled($data['customer_phone'] ?? null) ? trim($data['customer_phone']) : null),
                'note' => $data['note'] ?? null,
                'total' => $total,
                'paid' => '0.00',
                'status' => 'open',
                'created_by' => $by->id,
                'leased_at' => now(),
            ])->save();

            $levels = [];
            foreach ($lines as [$p, $qty, $lineTotal]) {
                $levels[] = [$p, (int) $p->stock_on_hand, (int) $p->stock_on_hand - $qty];
                $item = new LeaseItem;
                $item->forceFill([
                    'lease_id' => $lease->id, 'product_id' => $p->id, 'qty' => $qty,
                    'units_per_box' => max(1, $p->units_per_box), 'unit_price' => $p->selling_price,
                    'box_price' => $p->box_price, 'line_total' => $lineTotal,
                ])->save();
                $this->ledger->record($p, -$qty, MovementType::Sale, $item, $by, "Credit sale {$lease->number} · {$lease->customer_name}");
            }

            if (bccomp($deposit, '0', 2) > 0) {
                $this->addPayment($lease, $by, $deposit, 'First payment');
            }
            $this->plan($lease, $data['next_due_date'] ?? null, $data['next_due_amount'] ?? null);

            $this->logger->log('lease.created', $lease, new: [
                'number' => $lease->number, 'customer' => $lease->customer_name, 'total' => $total, 'deposit' => $deposit,
                'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'qty' => $l[1]], $lines),
            ], actor: $by);

            $notify = app(Notifier::class);
            foreach ($levels as [$p, $before, $after]) {
                $notify->stockLevel($p, $before, $after);
            }

            return $lease;
        });

        app(Notifier::class)->send('lease.created', "Credit sale {$lease->number}", "{$lease->customer_name} took goods worth GHS ".number_format((float) $lease->total, 2).'. Balance GHS '.number_format((float) $lease->balance(), 2).'.', "/credit-sales/{$lease->id}", [Role::Seller], except: $by);

        return $lease->fresh(['items.product', 'payments']);
    }

    /** A payment towards the balance; never more than what is owed. */
    public function pay(Lease $lease, User $by, string $amount, ?string $note = null, ?string $nextDate = null, ?string $nextAmount = null): Lease
    {
        return DB::transaction(function () use ($lease, $by, $amount, $note, $nextDate, $nextAmount) {
            /** @var Lease $locked */
            $locked = Lease::query()->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'paid') {
                throw new BusinessRuleException('This credit sale is already fully paid.', 'LEASE_PAID', 422, ['amount' => ['Nothing is owed on this credit sale.']]);
            }
            $amount = $this->money($amount);
            if (bccomp($amount, '0', 2) <= 0) {
                throw new BusinessRuleException('Enter an amount above 0.', 'VALIDATION_FAILED', 422, ['amount' => ['Enter an amount above 0.']]);
            }
            $this->assertWithin($amount, $locked->balance(), 'amount');
            $balanceAfter = bcsub($locked->balance(), $amount, 2);
            $this->assertPlan($nextAmount, $balanceAfter, $nextDate);

            $this->addPayment($locked, $by, $amount, $note);
            $this->plan($locked, $nextDate, $nextAmount);
            $this->logger->log('lease.payment', $locked, new: ['amount' => $amount, 'balance' => $locked->balance()], actor: $by);

            return $locked->fresh(['items.product', 'payments']);
        });
    }

    /** Plan (or clear) the next payment, as the customer asked. */
    public function schedule(Lease $lease, User $by, ?string $date, ?string $amount): Lease
    {
        return DB::transaction(function () use ($lease, $by, $date, $amount) {
            $locked = Lease::query()->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'paid') {
                throw new BusinessRuleException('This credit sale is already fully paid.', 'LEASE_PAID', 422);
            }
            $this->assertPlan($amount, $locked->balance(), $date);
            $this->plan($locked, $date, $amount);
            $this->logger->log('lease.scheduled', $locked, new: ['date' => $date, 'amount' => $amount], actor: $by);

            return $locked->fresh(['items.product', 'payments']);
        });
    }

    private function addPayment(Lease $lease, User $by, string $amount, ?string $note): void
    {
        $paid = bcadd((string) $lease->paid, $amount, 2);
        $balance = bcsub((string) $lease->total, $paid, 2);
        $payment = new LeasePayment;
        $payment->forceFill([
            'lease_id' => $lease->id, 'amount' => $amount, 'balance_after' => $balance,
            'note' => $note !== null ? mb_substr($note, 0, 255) : null, 'received_by' => $by->id, 'paid_at' => now(),
        ])->save();

        $done = bccomp($balance, '0', 2) === 0;
        $lease->forceFill([
            'paid' => $paid,
            'status' => $done ? 'paid' : 'open',
            'paid_at' => $done ? now() : null,
            'next_due_date' => $done ? null : $lease->next_due_date,
            'next_due_amount' => $done ? null : $lease->next_due_amount,
        ])->save();
    }

    private function plan(Lease $lease, ?string $date, ?string $amount): void
    {
        if ($lease->status === 'paid') {
            return;
        }
        $lease->forceFill([
            'next_due_date' => $date ? Carbon::parse($date)->toDateString() : null,
            'next_due_amount' => $date && filled($amount) ? $this->money((string) $amount) : ($date ? $lease->balance() : null),
        ])->save();
    }

    private function assertWithin(string $amount, string $max, string $field): void
    {
        if (bccomp($amount, '0', 2) < 0) {
            throw new BusinessRuleException('The amount cannot be below 0.', 'VALIDATION_FAILED', 422, [$field => ['The amount cannot be below 0.']]);
        }
        if (bccomp($amount, $max, 2) > 0) {
            $msg = 'That is more than what is owed. The most you can take is GHS '.number_format((float) $max, 2).'.';
            throw new BusinessRuleException($msg, 'AMOUNT_TOO_HIGH', 422, [$field => [$msg]]);
        }
    }

    private function assertPlan(?string $amount, string $balance, ?string $date): void
    {
        if ($date !== null && Carbon::parse($date)->lt(Carbon::today())) {
            throw new BusinessRuleException('Pick today or a later day.', 'VALIDATION_FAILED', 422, ['next_due_date' => ['Pick today or a later day.']]);
        }
        if (filled($amount)) {
            $amount = $this->money((string) $amount);
            if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, $balance, 2) > 0) {
                $msg = 'The planned amount must be above 0 and at most the balance (GHS '.number_format((float) $balance, 2).').';
                throw new BusinessRuleException($msg, 'AMOUNT_TOO_HIGH', 422, ['next_due_amount' => [$msg]]);
            }
        }
    }

    private function money(string $value): string
    {
        return bcadd(trim($value) === '' ? '0' : trim($value), '0', 2);
    }
}
