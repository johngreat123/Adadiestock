<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Setting;
use App\Models\Shop;
use App\Services\CategoryService;
use Throwable;

/**
 * The developer's list of ready-made categories. Every new shop starts with
 * them; the developer can add one to every shop at once; a shop owner sees
 * the ones they do not have yet as one-tap suggestions. Each shop's
 * categories stay its own: changing this list never renames or removes a
 * category a shop already has.
 */
class StarterCategories
{
    public const KEY = 'starter_categories';

    /** @var list<array{name: string, icon: string, colour: string}> */
    public const DEFAULT = [
        ['name' => 'Drinks', 'icon' => '🧃', 'colour' => 'tangerine'],
        ['name' => 'Food & provisions', 'icon' => '🥫', 'colour' => 'sun'],
        ['name' => 'Snacks & sweets', 'icon' => '🍫', 'colour' => 'rose'],
        ['name' => 'Toiletries', 'icon' => '🧼', 'colour' => 'sky'],
        ['name' => 'Beauty', 'icon' => '💄', 'colour' => 'lilac'],
        ['name' => 'Household', 'icon' => '🧽', 'colour' => 'leaf'],
        ['name' => 'Baby', 'icon' => '👶', 'colour' => 'sand'],
    ];

    /** @return list<array{name: string, icon: string, colour: string}> */
    public static function all(): array
    {
        $saved = Setting::get(self::KEY);

        return is_array($saved) ? array_values($saved) : self::DEFAULT;
    }

    /** @param list<array{name: string, icon?: string|null, colour?: string|null}> $items */
    public static function save(array $items, ?int $userId): void
    {
        $clean = [];
        foreach ($items as $item) {
            $name = preg_replace('/\s+/', ' ', trim((string) ($item['name'] ?? ''))) ?? '';
            if ($name === '' || isset($clean[mb_strtolower($name)])) {
                continue;
            }
            $clean[mb_strtolower($name)] = ['name' => mb_substr($name, 0, 80), 'icon' => (string) ($item['icon'] ?? '📦') ?: '📦', 'colour' => (string) ($item['colour'] ?? 'sand') ?: 'sand'];
        }
        Setting::put(self::KEY, array_values($clean), $userId);
    }

    /**
     * Give a shop the categories it does not have yet (by name, any case).
     *
     * @param  list<array{name: string, icon?: string|null, colour?: string|null}>|null  $items  null: the whole list
     * @return int how many were added
     */
    public static function addTo(Shop $shop, ?array $items = null): int
    {
        $before = CurrentShop::id();
        CurrentShop::set($shop->id);
        try {
            $have = Category::query()->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();
            $added = 0;
            foreach ($items ?? self::all() as $item) {
                if (in_array(mb_strtolower($item['name']), $have, true)) {
                    continue;
                }
                app(CategoryService::class)->create(['name' => $item['name'], 'icon' => $item['icon'] ?? null, 'colour' => $item['colour'] ?? null, 'is_active' => true]);
                $have[] = mb_strtolower($item['name']);
                $added++;
            }

            return $added;
        } catch (Throwable $e) {
            report($e); // a shop is never stopped from opening by its starter categories

            return 0;
        } finally {
            CurrentShop::set($before);
        }
    }

    /**
     * The ready-made categories this shop does not have yet.
     *
     * @return list<array{name: string, icon: string, colour: string}>
     */
    public static function missingHere(): array
    {
        $have = Category::query()->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();

        return array_values(array_filter(self::all(), fn ($c) => ! in_array(mb_strtolower($c['name']), $have, true)));
    }
}
