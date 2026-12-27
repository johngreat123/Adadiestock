<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\StockAdjustment;
use App\Services\StockAdjustmentService;
use App\Support\ApiResponse;
use App\Support\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockAdjustmentController extends Controller
{
    public function __construct(private readonly StockAdjustmentService $adjustments) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::StockAdjust->value), 403);
        $rows = StockAdjustment::query()
            ->with(['product:id,name,size,stock_on_hand', 'creator:id,name'])
            ->orderByDesc('id')
            ->limit(100)->get()
            ->map(fn (StockAdjustment $a) => $this->present($a));

        return ApiResponse::ok($rows);
    }

    /**
     * type: damage (qty = units damaged, stored negative), found (positive),
     * count_correction / other (signed qty).
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::StockAdjust->value), 403);
        $data = $request->validate([
            'product_id' => ['required', 'integer', CurrentShop::exists('products')],
            'type' => ['required', Rule::in(['damage', 'found', 'count_correction', 'other'])],
            'qty' => ['required', 'integer', 'not_in:0', 'min:-100000', 'max:100000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], ['reason.required' => 'A reason is required for every adjustment.', 'qty.not_in' => 'Enter a quantity other than 0.']);

        $data['qty'] = match ($data['type']) {
            'damage' => -abs($data['qty']),
            'found' => abs($data['qty']),
            default => $data['qty'],
        };

        $adjustment = $this->adjustments->create($request->user(), $data);

        return ApiResponse::ok($this->present($adjustment->load(['product', 'creator'])), status: 201);
    }

    /**
     * Stock count: counted quantities → applied count corrections.
     */
    public function stockCount(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::StockAdjust->value), 403);
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'distinct', CurrentShop::exists('products')],
            'items.*.counted' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $made = $this->adjustments->stockCount($request->user(), $data['items'], $data['reason'] ?? 'shelf count');

        return ApiResponse::ok(collect($made)->map(fn ($a) => $this->present($a->load(['product', 'creator'])))->all(), [
            'counted' => count($data['items']),
            'corrections' => count($made),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StockAdjustment $a): array
    {
        return [
            'id' => $a->id,
            'product' => $a->product ? ['id' => $a->product->id, 'name' => $a->product->name, 'size' => $a->product->size, 'stock_on_hand' => $a->product->stock_on_hand] : null,
            'type' => $a->type,
            'qty' => $a->qty,
            'reason' => $a->reason,
            'created_by' => $a->creator?->name,
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
