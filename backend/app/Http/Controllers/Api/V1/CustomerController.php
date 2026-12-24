<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\Sale;
use App\Support\ApiResponse;
use App\Support\Customers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Customers are not a separate list to keep up to date: they come from the
 * name/phone on sales and credit sales. Same phone = same customer (or the
 * same name when there is no phone). Read-only, for anyone who sees sales.
 */
class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesView->value), 403);
        $q = mb_strtolower(trim((string) $request->query('q', '')));

        $rows = [];
        foreach ($this->sales() as $s) {
            $k = Customers::key($s->customer_name, $s->customer_phone);
            $r = $rows[$k] ?? $this->blank($s->customer_name, $s->customer_phone);
            $r['sales_count']++;
            $r['sales_total'] = bcadd($r['sales_total'], $this->net($s), 2);
            $r = $this->touch($r, $s->customer_name, $s->customer_phone, $s->sold_at->toIso8601String());
            $rows[$k] = $r;
        }
        foreach (Lease::query()->get() as $l) {
            $k = Customers::key($l->customer_name, $l->customer_phone);
            if ($k === null) {
                continue;
            }
            $r = $rows[$k] ?? $this->blank($l->customer_name, $l->customer_phone);
            $r['credit_count']++;
            $r['credit_total'] = bcadd($r['credit_total'], (string) $l->total, 2);
            $r['owed'] = bcadd($r['owed'], $l->balance(), 2);
            $r = $this->touch($r, $l->customer_name, $l->customer_phone, $l->leased_at->toIso8601String());
            $rows[$k] = $r;
        }

        $list = collect($rows)->map(fn ($r, $k) => ['key' => $k] + $r)->values()
            ->when($q !== '', fn (Collection $c) => $c->filter(fn ($r) => str_contains(mb_strtolower((string) $r['name']), $q)
                || str_contains((string) $r['phone'], Customers::phone($q) ?? '§')))
            ->sortByDesc('last_at')->values();

        return ApiResponse::ok($list->take(300)->all(), [
            'count' => $list->count(),
            'owed' => $list->reduce(fn (string $s, $r) => bcadd($s, $r['owed'], 2), '0.00'),
        ]);
    }

    /** One customer: every sale and credit sale. */
    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesView->value), 403);
        $key = (string) $request->query('key', '');
        abort_unless(preg_match('/^[pn]:.{1,120}$/u', $key) === 1, 404);

        $sales = $this->sales()->filter(fn (Sale $s) => Customers::key($s->customer_name, $s->customer_phone) === $key)->values();
        $credit = Lease::query()->withCount('items')->orderByDesc('leased_at')->get()
            ->filter(fn (Lease $l) => Customers::key($l->customer_name, $l->customer_phone) === $key)->values();
        abort_if($sales->isEmpty() && $credit->isEmpty(), 404);

        $first = $sales->first() ?? $credit->first();
        $r = $this->blank($first->customer_name, $first->customer_phone);

        return ApiResponse::ok([
            'key' => $key,
            'name' => $r['name'],
            'phone' => $r['phone'],
            'sales_total' => $sales->reduce(fn (string $s, Sale $x) => bcadd($s, $this->net($x), 2), '0.00'),
            'credit_total' => $credit->reduce(fn (string $s, Lease $l) => bcadd($s, (string) $l->total, 2), '0.00'),
            'owed' => $credit->reduce(fn (string $s, Lease $l) => bcadd($s, $l->balance(), 2), '0.00'),
            'sales' => $sales->map(fn (Sale $s) => [
                'id' => $s->id, 'number' => $s->number, 'total' => $this->net($s), 'sold_at' => $s->sold_at->toIso8601String(),
                'items' => $s->items->map(fn ($i) => ['name' => $i->product?->name, 'qty' => $i->qty - $i->returned_qty, 'units_per_box' => $i->units_per_box])->filter(fn ($i) => $i['qty'] > 0)->values(),
            ])->all(),
            'credit' => $credit->map(fn (Lease $l) => [
                'id' => $l->id, 'number' => $l->number, 'total' => (string) $l->total, 'paid' => (string) $l->paid, 'balance' => $l->balance(),
                'status' => $l->status, 'items_count' => $l->items_count, 'leased_at' => $l->leased_at->toIso8601String(),
                'next_due_date' => $l->next_due_date?->toDateString(),
            ])->all(),
        ]);
    }

    /** @return Collection<int, Sale> */
    private function sales(): Collection
    {
        return Sale::query()->with('items.product')
            ->where(fn ($q) => $q->whereNotNull('customer_phone')->orWhereNotNull('customer_name'))
            ->orderByDesc('sold_at')->limit(5000)->get()
            ->filter(fn (Sale $s) => Customers::key($s->customer_name, $s->customer_phone) !== null)->values();
    }

    /** What the customer paid, less anything returned. */
    private function net(Sale $s): string
    {
        return $s->items->reduce(fn (string $sum, $i) => bcsub($sum, (string) $i->returned_amount, 2), (string) $s->total);
    }

    /** @return array<string, mixed> */
    private function blank(?string $name, ?string $phone): array
    {
        return ['name' => Customers::name($name), 'phone' => Customers::phone($phone), 'sales_count' => 0, 'sales_total' => '0.00',
            'credit_count' => 0, 'credit_total' => '0.00', 'owed' => '0.00', 'last_at' => null];
    }

    /**
     * Keep the newest name; fill a missing phone or name.
     *
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    private function touch(array $r, ?string $name, ?string $phone, string $at): array
    {
        $newer = $r['last_at'] === null || $at > $r['last_at'];
        if (($newer || $r['name'] === null) && Customers::name($name) !== null) {
            $r['name'] = Customers::name($name);
        }
        $r['phone'] ??= Customers::phone($phone);
        if ($newer) {
            $r['last_at'] = $at;
        }

        return $r;
    }
}
