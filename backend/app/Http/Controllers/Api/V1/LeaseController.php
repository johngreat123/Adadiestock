<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\LeaseItem;
use App\Models\LeasePayment;
use App\Services\LeaseService;
use App\Support\ApiResponse;
use App\Support\CurrentShop;
use App\Support\Phone;
use App\Support\Pricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Leases: goods taken now, paid in parts. */
class LeaseController extends Controller
{
    private const MONEY = ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'];

    public function __construct(private readonly LeaseService $leases) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesView->value), 403);
        $status = $request->query('status', 'open');
        $q = trim((string) $request->query('q', ''));

        $rows = Lease::query()->withCount('items')
            ->when(in_array($status, ['open', 'paid'], true), fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('customer_name', 'like', "%{$q}%")->orWhere('number', 'like', "%{$q}%")->orWhere('customer_phone', 'like', "%{$q}%")))
            ->orderByRaw('next_due_date IS NULL')->orderBy('next_due_date')->orderByDesc('leased_at')
            ->limit(200)->get();

        $open = Lease::query()->where('status', 'open');

        return ApiResponse::ok([
            'leases' => $rows->map(fn (Lease $l) => $this->summary($l))->values(),
            'totals' => [
                'open' => (clone $open)->count(),
                'owed' => bcadd((string) (clone $open)->selectRaw('COALESCE(SUM(total - paid), 0) AS owed')->value('owed'), '0', 2),
                'due_now' => (clone $open)->whereNotNull('next_due_date')->whereDate('next_due_date', '<=', Carbon::today())->count(),
            ],
        ]);
    }

    public function show(Request $request, Lease $lease): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesView->value), 403);

        return ApiResponse::ok($this->detail($lease->load(['items.product', 'payments.receiver', 'creator'])));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesCreate->value), 403);
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20', Phone::rule()],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', CurrentShop::exists('products')],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'deposit' => self::MONEY,
            'next_due_date' => ['nullable', 'date_format:Y-m-d'],
            'next_due_amount' => self::MONEY,
        ]);

        return ApiResponse::ok($this->detail($this->leases->create($request->user(), $data)), status: 201);
    }

    public function pay(Request $request, Lease $lease): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesCreate->value), 403);
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:255'],
            'next_due_date' => ['nullable', 'date_format:Y-m-d'],
            'next_due_amount' => self::MONEY,
        ]);

        return ApiResponse::ok($this->detail($this->leases->pay($lease, $request->user(), (string) $data['amount'], $data['note'] ?? null, $data['next_due_date'] ?? null, $data['next_due_amount'] ?? null)));
    }

    public function schedule(Request $request, Lease $lease): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesCreate->value), 403);
        $data = $request->validate([
            'next_due_date' => ['nullable', 'date_format:Y-m-d'],
            'next_due_amount' => self::MONEY,
        ]);

        return ApiResponse::ok($this->detail($this->leases->schedule($lease, $request->user(), $data['next_due_date'] ?? null, $data['next_due_amount'] ?? null)));
    }

    /** @return array<string, mixed> */
    private function summary(Lease $l): array
    {
        $due = $l->next_due_date;

        return [
            'id' => $l->id,
            'number' => $l->number,
            'customer_name' => $l->customer_name,
            'customer_phone' => $l->customer_phone,
            'total' => (string) $l->total,
            'paid' => (string) $l->paid,
            'balance' => $l->balance(),
            'status' => $l->status,
            'next_due_date' => $due?->toDateString(),
            'next_due_amount' => $l->next_due_amount !== null ? (string) $l->next_due_amount : null,
            'due' => $due === null ? null : ($due->isPast() && ! $due->isToday() ? 'overdue' : ($due->isToday() ? 'today' : 'later')),
            'items_count' => $l->items_count ?? $l->items()->count(),
            'leased_at' => $l->leased_at->toIso8601String(),
            'paid_at' => $l->paid_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Lease $l): array
    {
        $l->loadMissing(['items.product', 'payments.receiver', 'creator'])->loadCount('items');

        return $this->summary($l) + [
            'note' => $l->note,
            'created_by' => $l->creator?->name,
            'items' => $l->items->map(function (LeaseItem $i) {
                $split = Pricing::split($i->qty, max(1, $i->units_per_box));

                return [
                    'id' => $i->id, 'product_id' => $i->product_id, 'name' => $i->product?->name, 'size' => $i->product?->size,
                    'qty' => $i->qty, 'units_per_box' => $i->units_per_box, 'boxes' => $split['boxes'], 'loose' => $split['loose'],
                    'unit_price' => (string) $i->unit_price, 'box_price' => $i->box_price !== null ? (string) $i->box_price : null,
                    'line_total' => (string) $i->line_total,
                ];
            })->values(),
            'payments' => $l->payments->map(fn (LeasePayment $p) => [
                'id' => $p->id, 'amount' => (string) $p->amount, 'balance_after' => (string) $p->balance_after,
                'note' => $p->note, 'paid_at' => $p->paid_at->toIso8601String(), 'received_by' => $p->receiver?->name,
            ])->values(),
        ];
    }
}
