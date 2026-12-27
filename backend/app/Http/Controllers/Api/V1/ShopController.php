<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\Shop;
use App\Services\ShopService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A person creates their own shop (each person has one, and sees only
 * their own). The developer sees every shop and can hide or remove one.
 */
class ShopController extends Controller
{
    public function __construct(private readonly ShopService $shops) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80']]);
        $this->shops->create($request->user(), $data['name']);

        return ApiResponse::ok(['user' => new MeResource($request->user()->fresh())], status: 201);
    }

    /* ---------------------------- developer ---------------------------- */

    public function index(Request $request): JsonResponse
    {
        $this->admin($request);
        $count = fn (string $table) => DB::table($table)->whereNotNull('shop_id')->groupBy('shop_id')->selectRaw('shop_id, COUNT(*) AS n')->pluck('n', 'shop_id');
        [$products, $sales] = [$count('products'), $count('sales')];
        $value = DB::table('sales')->whereNotNull('shop_id')->groupBy('shop_id')->selectRaw('shop_id, SUM(total) AS v')->pluck('v', 'shop_id');
        $shops = Shop::query()->with('owner:id,name,email,phone')->withCount('users')->orderBy('name')->get()->map(fn (Shop $s) => $s->summary() + [
            'owner' => $s->owner?->only(['id', 'name', 'email', 'phone']),
            'users' => $s->users_count,
            'products' => (int) ($products[$s->id] ?? 0),
            'sales' => (int) ($sales[$s->id] ?? 0),
            'sales_value' => (string) ($value[$s->id] ?? '0'),
            'hidden_at' => $s->hidden_at?->toIso8601String(),
            'created_at' => $s->created_at?->toIso8601String(),
        ]);

        return ApiResponse::ok($shops);
    }

    public function hide(Request $request, Shop $shop): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return ApiResponse::ok($this->shops->hide($request->user(), $shop, $data['reason'] ?? null)->summary());
    }

    public function show(Request $request, Shop $shop): JsonResponse
    {
        $this->admin($request);

        return ApiResponse::ok($this->shops->show($request->user(), $shop)->summary());
    }

    /** Remove a shop and everything in it. The shop's name must be typed to confirm. */
    public function destroy(Request $request, Shop $shop): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['confirm' => ['required', 'string']]);
        if (mb_strtolower(trim($data['confirm'])) !== mb_strtolower(trim($shop->name))) {
            return ApiResponse::error('Type the shop name exactly to remove it.', 'VALIDATION_FAILED', 422, ['confirm' => ['Type the shop name exactly to remove it.']]);
        }

        return ApiResponse::ok(['removed' => $this->shops->remove($request->user(), $shop)]);
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->can(Permission::SystemAdmin->value), 403);
    }
}
