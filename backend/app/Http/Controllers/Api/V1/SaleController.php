<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\StoreSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\SaleReturnService;
use App\Services\SaleService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{
    public function __construct(private readonly SaleService $sales) {}

    /**
     * Sales for one day (default today), newest first, with day totals.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesView->value), 403);
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        $day = Carbon::parse($request->input('date', now()->toDateString()));
        $range = [$day->copy()->startOfDay(), $day->copy()->endOfDay()];

        $sales = Sale::query()->with(['seller', 'items.product'])
            ->whereBetween('sold_at', $range)
            ->orderByDesc('sold_at')->orderByDesc('id')
            ->get();

        $byMethod = Sale::query()->whereBetween('sold_at', $range)
            ->groupBy('payment_method')
            ->get(['payment_method', DB::raw('SUM(total) AS total'), DB::raw('COUNT(*) AS count')])
            ->mapWithKeys(fn ($r) => [$r->payment_method->value => ['total' => $r->total, 'count' => (int) $r->count]]);

        return ApiResponse::ok(SaleResource::collection($sales), [
            'date' => $day->toDateString(),
            'count' => $sales->count(),
            'total' => $sales->reduce(fn (string $sum, Sale $s) => bcadd($sum, (string) $s->total, 2), '0.00'),
            'by_method' => $byMethod,
        ]);
    }

    public function show(Request $request, Sale $sale): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesView->value), 403);

        return ApiResponse::ok(new SaleResource($sale->load(['seller', 'items.product'])));
    }

    /**
     * Return items from a sale (owner): back on the shelf, or written off as damaged.
     */
    public function return(Request $request, Sale $sale, SaleReturnService $returns): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesReturn->value), 403);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sale_item_id' => ['required', 'integer', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.restock' => ['sometimes', 'boolean'],
        ], ['reason.required' => 'Give a reason for the return.']);

        $result = $returns->return($request->user(), $sale, $data['items'], $data['reason']);

        return ApiResponse::ok(new SaleResource($result['sale']->load(['seller', 'items.product'])), ['refund' => $result['refund']]);
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        $result = $this->sales->create($request->user(), $request->validated());

        return ApiResponse::ok(
            new SaleResource($result['sale']->load(['seller', 'items.product'])),
            ['replayed' => $result['replayed']],
            $result['replayed'] ? 200 : 201,
        );
    }
}
