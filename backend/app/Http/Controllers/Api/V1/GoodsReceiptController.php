<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\GoodsReceipts\StoreGoodsReceiptRequest;
use App\Http\Resources\GoodsReceiptResource;
use App\Models\GoodsReceipt;
use App\Services\GoodsReceiptService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoodsReceiptController extends Controller
{
    public function __construct(private readonly GoodsReceiptService $receipts) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::GoodsView->value), 403);
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        $page = GoodsReceipt::query()
            ->with(['receivedBy', 'items'])
            ->orderByDesc('received_on')->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::ok(GoodsReceiptResource::collection($page->getCollection()), [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
        ]);
    }

    public function show(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        abort_unless($request->user()->can(Permission::GoodsView->value), 403);

        return ApiResponse::ok(new GoodsReceiptResource($goodsReceipt->load(['receivedBy', 'items.product'])));
    }

    public function store(StoreGoodsReceiptRequest $request): JsonResponse
    {
        $receipt = $this->receipts->receive($request->user(), $request->validated());

        return ApiResponse::ok(new GoodsReceiptResource($receipt->load(['receivedBy', 'items.product'])), status: 201);
    }
}
