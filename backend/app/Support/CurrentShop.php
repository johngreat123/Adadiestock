<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * The shop the signed-in person works in, for this request. Every shop
 * table (products, sales, stock, …) is filtered by it, so nobody ever sees
 * another person's shop.
 *
 * null  = no person (nightly jobs, the developer): no filter.
 * 0     = a person without a shop yet: they see nothing until they create one.
 */
class CurrentShop
{
    private static ?int $id = null;

    private static ?Shop $shop = null;

    public static function set(?int $id): void
    {
        self::$id = $id;
        self::$shop = null;
    }

    public static function id(): ?int
    {
        return self::$id;
    }

    public static function active(): bool
    {
        return self::$id !== null;
    }

    public static function shop(): ?Shop
    {
        if (! self::$id) {
            return null;
        }

        return self::$shop ??= Shop::query()->find(self::$id);
    }

    /** The shop's name, for receipts, reports and emails. */
    public static function name(): string
    {
        return (string) (self::shop()?->name ?: config('app.name', 'ShopStock'));
    }

    /** Limit a raw query (DB::table) to the current shop. */
    public static function scope(Builder $query, string $column = 'shop_id'): Builder
    {
        return self::$id === null ? $query : $query->where($column, self::$id);
    }

    /** Rule::unique within the current shop. */
    public static function unique(string $table, string $column): Unique
    {
        $rule = new Unique($table, $column);

        return self::$id === null ? $rule : $rule->where('shop_id', self::$id);
    }

    /** Rule::exists within the current shop. */
    public static function exists(string $table, string $column = 'id'): Exists
    {
        $rule = new Exists($table, $column);

        return self::$id === null ? $rule : $rule->where('shop_id', self::$id);
    }
}
