<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Products\ProductRequest;
use App\Http\Requests\Products\ProductSizesRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPriceHistory;
use App\Services\ProductImageService;
use App\Services\ProductService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $products,
        private readonly ProductImageService $images,
    ) {}

    /**
     * Filters: q (name/brand/sku/barcode), category_id,
     * status = active (default) | archived | all, stock = available (> 0, what can be sold) | in | low | out.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,archived,all'],
            'stock' => ['nullable', 'in:available,in,low,out'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $status = $request->input('status', 'active');
        $q = trim((string) $request->input('q'));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $page = Product::query()
            ->with(['category', 'images'])
            ->when($status === 'active', fn ($b) => $b->whereNull('archived_at')->where('is_active', true))
            ->when($status === 'archived', fn ($b) => $b->whereNotNull('archived_at'))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('brand', 'like', $like)
                ->orWhere('sku', $q)
                ->orWhere('barcode', $q)))
            ->when($request->filled('category_id'), fn ($b) => $b->where('category_id', $request->integer('category_id')))
            ->when($request->input('stock') === 'available', fn ($b) => $b->where('stock_on_hand', '>', 0))
            ->when($request->input('stock') === 'out', fn ($b) => $b->where('stock_on_hand', 0))
            ->when($request->input('stock') === 'low', fn ($b) => $b->where('stock_on_hand', '>', 0)->whereColumn('stock_on_hand', '<=', 'reorder_level'))
            ->when($request->input('stock') === 'in', fn ($b) => $b->whereColumn('stock_on_hand', '>', 'reorder_level'))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50));

        return ApiResponse::ok(ProductResource::collection($page->getCollection()), [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function show(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        return ApiResponse::ok(new ProductResource($product->load(['category', 'images'])));
    }

    /**
     * Find an active product by scanned barcode (or typed SKU) for the POS.
     */
    public function lookup(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:64']])['code']);

        $product = Product::query()
            ->with(['category', 'images'])
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('sku', strtoupper($code)))
            ->first();

        abort_if($product === null, 404);

        return ApiResponse::ok(new ProductResource($product));
    }

    public function store(ProductRequest $request): JsonResponse
    {
        $product = $this->products->create($request->user(), $request->productData(), $request->boolean('confirm_duplicate'), $request->openingStock());

        return ApiResponse::ok(new ProductResource($product->load(['category', 'images'])), status: 201);
    }

    /**
     * One product in several sizes: each size becomes its own product (own
     * price, stock, barcode), with the stock in hand as opening stock. All
     * or nothing: if one size cannot be saved, none is.
     */
    public function storeSizes(ProductSizesRequest $request): JsonResponse
    {
        $d = $request->validated();
        $base = ['name' => $d['name'], 'brand' => $d['brand'] ?? null, 'category_id' => $d['category_id'], 'unit' => $d['unit'] ?? 'piece',
            'reorder_level' => $d['reorder_level'] ?? 0, 'is_active' => true];
        $created = DB::transaction(fn () => array_map(fn (array $s) => $this->products->create(
            $request->user(),
            $base + ['size' => $s['size'], 'selling_price' => $s['selling_price'], 'cost_price' => $s['cost_price'] ?? null],
            $request->boolean('confirm_duplicate'),
            (int) ($s['opening_stock'] ?? 0),
        ), $d['sizes']));

        return ApiResponse::ok(ProductResource::collection(collect($created)->map(fn (Product $p) => $p->load(['category', 'images']))), status: 201);
    }

    public function update(ProductRequest $request, Product $product): JsonResponse
    {
        $product = $this->products->update($request->user(), $product, $request->productData(), $request->boolean('confirm_duplicate'));

        return ApiResponse::ok(new ProductResource($product->load(['category', 'images'])));
    }

    public function archive(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('archive', $product);

        return ApiResponse::ok(new ProductResource($this->products->archive($request->user(), $product)->load(['category', 'images'])));
    }

    public function restore(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('archive', $product);

        return ApiResponse::ok(new ProductResource($this->products->restore($request->user(), $product)->load(['category', 'images'])));
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);
        $this->products->delete($request->user(), $product, $this->images);

        return ApiResponse::ok(null);
    }

    public function priceHistory(Product $product): JsonResponse
    {
        Gate::authorize('viewCost', Product::class);

        $rows = $product->priceHistory()->with('changedBy:id,name')->limit(100)->get()
            ->map(fn (ProductPriceHistory $h) => [
                'id' => $h->id,
                'field' => $h->field,
                'old_price' => $h->old_price,
                'new_price' => $h->new_price,
                'changed_by' => $h->changedBy?->name,
                'created_at' => $h->created_at?->toIso8601String(),
            ]);

        return ApiResponse::ok($rows);
    }

    public function addImage(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('update', $product);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000']]);

        $this->images->add($request->user(), $product, $request->file('image'));

        return ApiResponse::ok(new ProductResource($product->load(['category', 'images'])), status: 201);
    }

    public function removeImage(Request $request, Product $product, ProductImage $image): JsonResponse
    {
        Gate::authorize('update', $product);
        abort_if($image->product_id !== $product->id, 404);

        $this->images->remove($request->user(), $image);

        return ApiResponse::ok(new ProductResource($product->load(['category', 'images'])));
    }
}
