<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\GoodsReceiptService;
use App\Services\ProductService;
use App\Services\SaleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Demo shop: 5 categories, 20 products (many sold by the box), 3 stock counts
 * and ~3 weeks of sales. Everything goes through the real services, so the
 * ledger, receipt numbers and audit log are exactly what the app produces.
 */
class DemoShopSeeder extends Seeder
{
    private const CATEGORIES = [
        ['Cosmetics & Skincare', '🧴', 'sun'],
        ['Toiletries', '🧼', 'sky'],
        ['Detergents & Cleaning', '🫧', 'leaf'],
        ['Food & Beverages', '🥫', 'tangerine'],
        ['Essentials', '🛒', 'sand'],
    ];

    /** name, brand, category index, size, unit, selling, cost, reorder, barcode */
    private const PRODUCTS = [
        ['Moisturising Lotion', 'CeraVe', 0, '473 ml', 'bottle', '180.00', '120.00', 6, '3337875597180'],
        ['Hydrating Cleanser', 'CeraVe', 0, '236 ml', 'bottle', '150.00', '98.00', 5, '3337875597197'],
        ['Nivea Creme', 'Nivea', 0, '150 ml', 'piece', '85.00', '52.00', 8, '4005808158829'],
        ['Shea Butter', 'Palmer\'s', 0, '200 g', 'piece', '95.00', '58.00', 6, null],
        ['Cocoa Butter Lotion', 'Vaseline', 0, '400 ml', 'bottle', '110.00', '70.00', 6, null],
        ['Irish Spring Original', 'Irish Spring', 1, 'Pack of 6', 'pack', '75.00', '45.00', 10, '0035000263000'],
        ['Irish Spring Aloe', 'Irish Spring', 1, 'Pack of 3', 'pack', '42.00', '26.00', 10, null],
        ['Sure Antiperspirant Spray', 'Sure', 1, '250 ml', 'piece', '45.00', '27.00', 12, '8710447275532'],
        ['Dove Body Wash', 'Dove', 1, '450 ml', 'bottle', '70.00', '44.00', 8, null],
        ['Colgate Toothpaste', 'Colgate', 1, '100 ml', 'piece', '28.00', '15.00', 15, null],
        ['Persil Bio Washing Powder', 'Persil', 2, '2.6 kg', 'pack', '165.00', '110.00', 5, '8710908108225'],
        ['Fairy Washing Up Liquid', 'Fairy', 2, '780 ml', 'bottle', '55.00', '33.00', 8, null],
        ['Ariel Pods', 'Ariel', 2, '38 pods', 'pack', '190.00', '128.00', 4, null],
        ['Comfort Fabric Conditioner', 'Comfort', 2, '1.16 L', 'bottle', '80.00', '50.00', 6, null],
        ['Milo Cereal', 'Nestlé', 3, '330 g', 'piece', '120.00', '78.00', 6, '7613035838695'],
        ['Milo Powder', 'Nestlé', 3, '400 g', 'piece', '95.00', '60.00', 8, null],
        ['Quaker Oats', 'Quaker', 3, '1 kg', 'pack', '75.00', '46.00', 6, null],
        ['Lipton Yellow Label Tea', 'Lipton', 3, '100 bags', 'pack', '48.00', '29.00', 10, null],
        ['Pampers Baby Wipes', 'Pampers', 4, 'Pack of 4', 'pack', '85.00', '54.00', 6, null],
        ['Always Ultra Pads', 'Always', 4, 'Pack of 14', 'pack', '38.00', '22.00', 12, null],
    ];

    /** The real "today", captured before the clock is moved for back-dating. */
    private Carbon $today;

    /** Pieces per carton for the demo products, by product name. */
    private const PER_BOX = [
        'Moisturising Lotion' => 12, 'Hydrating Cleanser' => 12, 'Nivea Creme' => 24, 'Shea Butter' => 24,
        'Irish Spring Original' => 12, 'Irish Spring Aloe' => 12, 'Sure Antiperspirant Spray' => 24,
        'Colgate Toothpaste' => 48, 'Persil Bio Washing Powder' => 6, 'Fairy Washing Up Liquid' => 12,
        'Milo Cereal' => 12, 'Milo Powder' => 24, 'Lipton Yellow Label Tea' => 12, 'Always Ultra Pads' => 24,
    ];

    public function run(): void
    {
        $this->today = Carbon::today();
        $owner = User::query()->where('email', 'ama@shopstock.test')->firstOrFail();

        Carbon::setTestNow($this->today->copy()->subDays(24)->setTime(9, 0));
        auth()->setUser($owner); // audit entries are attributed to Ama


        $categories = [];
        foreach (self::CATEGORIES as [$name, $icon, $colour]) {
            $categories[] = Category::query()->where('name', $name)->first()
                ?? app(CategoryService::class)->create(['name' => $name, 'icon' => $icon, 'colour' => $colour]);
        }

        $products = [];
        foreach (self::PRODUCTS as [$name, $brand, $cat, $size, $unit, $sell, $cost, $reorder, $barcode]) {
            $products[] = Product::query()->where('name', $name)->first() ?? app(ProductService::class)->create($owner, [
                'name' => $name, 'brand' => $brand, 'category_id' => $categories[$cat]->id,
                'size' => $size, 'unit' => $unit, 'selling_price' => $sell, 'cost_price' => $cost,
                'reorder_level' => $reorder, 'barcode' => $barcode, 'units_per_box' => self::PER_BOX[$name] ?? 1,
                // A full box sells for about 10% less than its pieces.
                'box_price' => isset(self::PER_BOX[$name]) ? bcmul(bcmul($sell, (string) self::PER_BOX[$name], 2), '0.90', 0).'.00' : null,
            ]);
        }

        // Three stock counts: a big first one, a top-up, and a recent one with some damage.
        $this->receive($owner, $products, daysAgo: 23, qty: fn ($i) => 18 + ($i % 4) * 6, damaged: fn ($i) => 0);
        $this->receive($owner, array_slice($products, 0, 12), daysAgo: 12, qty: fn ($i) => 12, damaged: fn ($i) => $i === 2 ? 1 : 0);
        $this->receive($owner, array_slice($products, 10), daysAgo: 2, qty: fn ($i) => 10, damaged: fn ($i) => $i === 0 ? 2 : 0);

        $this->sellForDays($owner, $products, days: 22);

        Carbon::setTestNow();
    }

    /**
     * @param  list<Product>  $products
     */
    private function receive(User $owner, array $products, int $daysAgo, callable $qty, callable $damaged): void
    {
        Carbon::setTestNow($this->today->copy()->subDays($daysAgo)->setTime(10, 30));
        $items = [];
        foreach (array_values($products) as $i => $p) {
            $items[] = ['product_id' => $p->id, 'quantity' => $qty($i), 'damaged' => $damaged($i)];
        }
        app(GoodsReceiptService::class)->receive($owner, [
            'received_on' => now()->toDateString(), 'items' => $items,
            'notes' => 'Stock counted in',
        ]);
    }

    /**
     * Deterministic, realistic-looking sales: busier on Saturdays, CeraVe
     * and Irish Spring sell fastest (they become "High demand").
     *
     * @param  list<Product>  $products
     */
    private function sellForDays(User $owner, array $products, int $days): void
    {
        $fast = [0, 5, 7, 14]; // CeraVe lotion, Irish Spring, Sure, Milo cereal
        mt_srand(2026);

        for ($d = $days; $d >= 0; $d--) {
            $day = $this->today->copy()->subDays($d);
            $salesToday = $day->isSaturday() ? 9 : ($day->isSunday() ? 3 : 5);

            for ($s = 0; $s < $salesToday; $s++) {
                Carbon::setTestNow($day->copy()->setTime(9 + $s, mt_rand(0, 59)));
                $lines = [];
                $pick = mt_rand(0, 9) < 6 ? $fast[mt_rand(0, 3)] : mt_rand(0, count($products) - 1);
                $lines[$pick] = mt_rand(1, 2);
                if (mt_rand(0, 2) === 0) {
                    $lines[mt_rand(0, count($products) - 1)] = 1;
                }

                $items = [];
                foreach ($lines as $index => $qty) {
                    $p = $products[$index]->fresh();
                    if ($p->stock_on_hand >= $qty) {
                        $items[] = ['product_id' => $p->id, 'qty' => $qty];
                    }
                }
                if ($items === []) {
                    continue;
                }

                app(SaleService::class)->create($owner, [
                    'idempotency_key' => (string) Str::uuid(),
                    'payment_method' => ['cash', 'momo', 'cash', 'card'][mt_rand(0, 3)],
                    'momo_ref' => 'MP'.mt_rand(100000, 999999),
                    'items' => $items,
                ]);
            }
        }
    }
}
