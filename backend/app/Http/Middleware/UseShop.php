<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Support\ApiResponse;
use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out the signed-in person's shop for this request, so every shop
 * table shows only that shop's rows. A person without a shop sees nothing
 * and is asked to create one; a shop the developer has hidden cannot be
 * opened. The developer is not tied to a shop.
 */
class UseShop
{
    /** Routes that need a shop (everything about products, stock, sales and reports). */
    private const SHOP_ROUTES = ['categories.', 'settings.', 'products.', 'dashboard', 'goods-receipts.', 'sales.', 'customers.', 'leases.', 'stock-adjustments.', 'stock-counts.', 'reports.', 'mail.export'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || $user->role === Role::Developer) {
            CurrentShop::set(null);

            return $next($request);
        }
        CurrentShop::set((int) ($user->shop_id ?? 0));

        $route = (string) $request->route()?->getName();
        $needsShop = false;
        foreach (self::SHOP_ROUTES as $prefix) {
            if ($route === $prefix || str_starts_with($route, $prefix)) {
                $needsShop = true;
                break;
            }
        }
        if ($needsShop) {
            $shop = CurrentShop::shop();
            if ($shop === null) {
                return ApiResponse::error('Create your shop first: give it a name.', 'SHOP_REQUIRED', 409);
            }
            if ($shop->isHidden()) {
                return ApiResponse::error('This shop has been closed by support.'.($shop->hidden_reason ? ' '.$shop->hidden_reason : ''), 'SHOP_HIDDEN', 423);
            }
        }

        return $next($request);
    }
}
