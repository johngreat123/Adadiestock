<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Support\CurrentShop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the Home screen: Sales card, Stock Status donut, last goods
 * received, low stock and high demand.
 */
class DashboardService
{
    /** "High demand": sold in the last 30 days ≥ 2 × stock on hand, and at least this many sold. */
    public const HIGH_DEMAND_MIN_SOLD = 10;

    /**
     * @return array<string, mixed>
     */
    public function summary(string $period = 'month'): array
    {
        $today = Carbon::today();
        $from = match ($period) {
            'week' => $today->copy()->startOfWeek(),
            'today' => $today->copy(),
            default => $today->copy()->startOfMonth(),
        };

        return [
            'sales' => $this->sales($from, $today),
            'stock' => $this->stock(),
            'last_receipt' => $this->lastReceipt(),
            'low_stock' => $this->lowStock(),
            'high_demand' => $this->highDemand(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sales(Carbon $from, Carbon $today): array
    {
        // Line-level so returns are netted per line; totals are exact decimals from MySQL.
        $lines = fn () => CurrentShop::scope(DB::table('sale_items as si'), 'si.shop_id')
            ->join('sales as s', 's.id', '=', 'si.sale_id');

        $sum = fn (Carbon $a, Carbon $b) => $lines()
            ->whereBetween('s.sold_at', [$a->copy()->startOfDay(), $b->copy()->endOfDay()])
            ->selectRaw('COALESCE(SUM(si.line_total - si.returned_amount), 0) AS total, COUNT(DISTINCT s.id) AS sales, COALESCE(SUM(si.qty), 0) AS units, COALESCE(SUM(si.returned_qty), 0) AS returned')
            ->first();

        $todayRow = $sum($today, $today);
        $periodRow = $sum($from, $today);

        // Last 7 days for the bar chart.
        $daily = $lines()
            ->where('s.sold_at', '>=', $today->copy()->subDays(6)->startOfDay())
            ->groupByRaw('DATE(s.sold_at)')
            ->selectRaw('DATE(s.sold_at) AS day, SUM(si.line_total - si.returned_amount) AS total')
            ->pluck('total', 'day');

        $bars = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $bars[] = ['date' => $d->toDateString(), 'label' => $d->format('D'), 'total' => (string) ($daily[$d->toDateString()] ?? '0.00')];
        }

        return [
            'today_total' => (string) $todayRow->total,
            'today_count' => (int) $todayRow->sales,
            'period_total' => (string) $periodRow->total,
            'period_count' => (int) $periodRow->sales,
            'period_units' => (int) $periodRow->units,
            'period_returned' => (int) $periodRow->returned,
            'last_7_days' => $bars,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function stock(): array
    {
        $row = Product::query()
            ->whereNull('archived_at')->where('is_active', true)
            ->selectRaw('COALESCE(SUM(stock_on_hand), 0) AS units,
                SUM(CASE WHEN stock_on_hand > reorder_level THEN 1 ELSE 0 END) AS in_stock,
                SUM(CASE WHEN stock_on_hand > 0 AND stock_on_hand <= reorder_level THEN 1 ELSE 0 END) AS low_stock,
                SUM(CASE WHEN stock_on_hand = 0 THEN 1 ELSE 0 END) AS out_of_stock,
                COUNT(*) AS products')
            ->first();

        $damaged = (int) CurrentShop::scope(DB::table('goods_receipt_items as i'), 'i.shop_id')
            ->sum('i.damaged')
            + (int) abs((int) CurrentShop::scope(DB::table('stock_movements as m'), 'm.shop_id')->where('m.type', 'damage')
                ->sum('m.qty'));

        return [
            'total_units' => (int) $row->units,
            'products' => (int) $row->products,
            'in_stock' => (int) $row->in_stock,
            'low_stock' => (int) $row->low_stock,
            'out_of_stock' => (int) $row->out_of_stock,
            'damaged_units' => $damaged,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lastReceipt(): ?array
    {
        $r = GoodsReceipt::query()->with('items')
            ->orderByDesc('received_on')->orderByDesc('id')->first();

        return $r ? [
            'id' => $r->id,
            'reference' => $r->reference,
            'received_on' => $r->received_on->toDateString(),
            'days_ago' => (int) $r->received_on->diffInDays(Carbon::today()),
            'lines' => $r->items->count(),
            'units' => (int) $r->items->sum('quantity'),
            'damaged' => (int) $r->items->sum('damaged'),
        ] : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lowStock(): array
    {
        return Product::query()
            ->whereNull('archived_at')->where('is_active', true)
            ->whereColumn('stock_on_hand', '<=', 'reorder_level')
            ->orderBy('stock_on_hand')->limit(5)
            ->get(['id', 'name', 'size', 'stock_on_hand', 'reorder_level'])
            ->map(fn (Product $p) => $p->only(['id', 'name', 'size', 'stock_on_hand', 'reorder_level']))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function highDemand(): array
    {
        $sold = CurrentShop::scope(DB::table('sale_items as si'), 'si.shop_id')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('s.sold_at', '>=', Carbon::today()->subDays(29)->startOfDay())
            ->groupBy('si.product_id')
            ->selectRaw('si.product_id, SUM(si.qty - si.returned_qty) AS sold');

        return Product::query()
            ->joinSub($sold, 'd', 'd.product_id', '=', 'products.id')
            ->whereNull('archived_at')
            ->where('d.sold', '>=', self::HIGH_DEMAND_MIN_SOLD)
            ->whereRaw('d.sold >= 2 * products.stock_on_hand')
            ->orderByRaw('d.sold - products.stock_on_hand DESC')
            ->limit(5)
            ->get(['products.id', 'products.name', 'products.brand', 'products.size', 'products.stock_on_hand', 'd.sold'])
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'brand' => $p->brand, 'size' => $p->size,
                'stock_on_hand' => (int) $p->stock_on_hand, 'sold_30_days' => (int) $p->sold,
            ])
            ->all();
    }
}
