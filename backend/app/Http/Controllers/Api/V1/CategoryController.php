<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Categories\CategoryRequest;
use App\Http\Requests\Categories\ReorderCategoriesRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CategoryService;
use App\Support\ApiResponse;
use App\Support\StarterCategories;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    /**
     * Managers see all categories with product counts; everyone else sees
     * only active categories (for the filter chips).
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);
        $canManage = $request->user()->can(Permission::CategoriesManage->value);

        $categories = Category::query()
            ->ordered()
            ->when(! $canManage || $request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->when($canManage, fn ($q) => $q->withCount('products'))
            ->get();

        return ApiResponse::ok(CategoryResource::collection($categories));
    }

    /** Ready-made categories (from the developer) this shop does not have yet. */
    public function suggestions(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::CategoriesManage->value), 403);

        return ApiResponse::ok(StarterCategories::missingHere());
    }

    public function show(Request $request, Category $category): JsonResponse
    {
        Gate::authorize('view', $category);
        if ($request->user()->can(Permission::CategoriesManage->value)) {
            $category->loadCount('products');
        } elseif (! $category->is_active) {
            abort(404);
        }

        return ApiResponse::ok(new CategoryResource($category));
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($request->validated());

        return ApiResponse::ok(new CategoryResource($category->loadCount('products')), status: 201);
    }

    public function update(CategoryRequest $request, Category $category): JsonResponse
    {
        $category = $this->categories->update($category, $request->validated());

        return ApiResponse::ok(new CategoryResource($category->loadCount('products')));
    }

    public function reorder(ReorderCategoriesRequest $request): JsonResponse
    {
        $this->categories->reorder($request->validated('ids'));

        return ApiResponse::ok(CategoryResource::collection(Category::query()->ordered()->withCount('products')->get()));
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('delete', $category);
        $this->categories->delete($category);

        return ApiResponse::ok(null);
    }
}
