<?php

namespace App\Enums;

/**
 * Fine-grained permissions. Policies check these, never role names, so the
 * mapping below is the single place that decides who may do what.
 */
enum Permission: string
{
    case CategoriesManage = 'categories.manage';
    case ProductsView = 'products.view';
    case ProductsManage = 'products.manage';
    case PricesChange = 'prices.change';
    case CostView = 'cost.view';
    case GoodsView = 'goods.view';
    case GoodsReceive = 'goods.receive';
    case SalesCreate = 'sales.create';
    case SalesView = 'sales.view';
    case SalesReturn = 'sales.return';
    case StockAdjust = 'stock.adjust';
    case ReportsView = 'reports.view';
    case SettingsManage = 'settings.manage';
    case UsersManage = 'users.manage';
    case ActivityView = 'activity.view';
    case SystemAdmin = 'system.admin';

    /**
     * @return list<self>
     */
    public static function forRole(Role $role): array
    {
        return match ($role) {
            // The developer monitors and configures: he sees everything but
            // does not sell, count stock in, or add/edit products and prices.
            Role::Developer => array_values(array_filter(
                self::cases(),
                fn (self $p) => ! in_array($p, self::shopWork(), true),
            )),
            // The shop manager does everything in the shop, except what the
            // developer has switched off (Support → Shop manager access);
            // account support and system administration stay with the developer.
            Role::Seller => array_values(array_filter(
                self::sellerChoices(),
                fn (self $p) => ! in_array($p->value, self::blockedForSeller(), true),
            )),
        };
    }

    /** Day-to-day shop work: the shop manager's job, not the developer's. @return list<self> */
    public static function shopWork(): array
    {
        return [self::SalesCreate, self::SalesReturn, self::GoodsReceive, self::ProductsManage, self::PricesChange, self::StockAdjust];
    }

    /** What the developer can switch on or off for the shop manager. @return list<self> */
    public static function sellerChoices(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $p) => ! in_array($p, [self::UsersManage, self::SystemAdmin], true),
        ));
    }

    /** @return list<string> */
    public static function blockedForSeller(): array
    {
        try {
            $blocked = \App\Models\Setting::get('seller_blocked_permissions');
        } catch (\Throwable) {
            return []; // tables not created yet (first install)
        }

        return is_array($blocked) ? array_values(array_map('strval', $blocked)) : [];
    }
}
