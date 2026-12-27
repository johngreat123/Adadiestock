<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Models\Product;
use App\Support\CurrentShop;
use App\Support\Pricing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reports for the owner: totals for any date range, sales per day, by
 * category, top products, payment split, and the full stock list with
 * stock value. All money is summed in MySQL DECIMAL and returned as strings.
 * Figures are net of returns: what customers paid (line_total, with box
 * pricing) minus what was refunded (returned_amount).
 */
class ReportService
{
    /**
     * @return array<string, mixed>
     */
    public function sales(Carbon $from, Carbon $to, bool $withCost): array
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $lines = fn () => CurrentShop::scope(DB::table('sale_items as si'), 'si.shop_id')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->whereBetween('s.sold_at', $range);

        $net = '(si.line_total - si.returned_amount)';
        // Lines without a buying price add no profit (their cost = their revenue).
        $netCost = 'CASE WHEN si.unit_cost IS NULL THEN (si.line_total - si.returned_amount) ELSE si.unit_cost * (si.qty - si.returned_qty) END';

        $totals = $lines()->selectRaw("
            COALESCE(SUM({$net}), 0) AS net_sales,
            COALESCE(SUM(si.returned_amount), 0) AS returns_value,
            COALESCE(SUM(si.qty - si.returned_qty), 0) AS units,
            COALESCE(SUM(si.returned_qty), 0) AS returned_units,
            COUNT(DISTINCT s.id) AS sales_count,
            COALESCE(SUM({$net}) - SUM({$netCost}), 0) AS profit")->first();

        $daily = $lines()->groupByRaw('DATE(s.sold_at)')
            ->selectRaw("DATE(s.sold_at) AS day, SUM({$net}) AS total, SUM({$net}) - SUM({$netCost}) AS profit, COUNT(DISTINCT s.id) AS count, SUM(si.qty - si.returned_qty) AS units")
            ->get()->keyBy('day');

        $days = [];
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $row = $daily->get($d->toDateString());
            $days[] = array_filter([
                'date' => $d->toDateString(),
                'total' => $this->money($row->total ?? 0),
                'count' => (int) ($row->count ?? 0),
                'units' => (int) ($row->units ?? 0),
                'profit' => $withCost ? $this->money($row->profit ?? 0) : null,
            ], fn ($v) => $v !== null);
        }

        $byCategory = $lines()
            ->join('products as p', 'p.id', '=', 'si.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->groupBy('c.id', 'c.name', 'c.icon')
            ->selectRaw("c.id, c.name, c.icon, SUM({$net}) AS total, SUM(si.qty - si.returned_qty) AS units")
            ->orderByDesc('total')->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'icon' => $r->icon, 'total' => $this->money($r->total), 'units' => (int) $r->units])
            ->all();

        $topProducts = $lines()
            ->join('products as p', 'p.id', '=', 'si.product_id')
            ->groupBy('p.id', 'p.name', 'p.size')
            ->selectRaw("p.id, p.name, p.size, SUM(si.qty - si.returned_qty) AS units, SUM({$net}) AS total")
            ->orderByDesc('units')->limit(10)->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'size' => $r->size, 'units' => (int) $r->units, 'total' => $this->money($r->total)])
            ->all();

        $byPayment = CurrentShop::scope(DB::table('sales as s'), 's.shop_id')
            ->join('sale_items as si', 'si.sale_id', '=', 's.id')
            ->whereBetween('s.sold_at', $range)
            ->groupBy('s.payment_method')
            ->selectRaw("s.payment_method, SUM({$net}) AS total, COUNT(DISTINCT s.id) AS count")
            ->get()
            ->map(fn ($r) => ['method' => $r->payment_method, 'total' => $this->money($r->total), 'count' => (int) $r->count])
            ->sortByDesc(fn ($r) => (float) $r['total'])->values()->all();

        $count = (int) $totals->sales_count;

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'totals' => array_filter([
                'net_sales' => $this->money($totals->net_sales),
                'sales_count' => $count,
                'units' => (int) $totals->units,
                'average_sale' => $count > 0 ? bcdiv((string) $totals->net_sales, (string) $count, 2) : '0.00',
                'returns_value' => $this->money($totals->returns_value),
                'returned_units' => (int) $totals->returned_units,
                'profit' => $withCost ? $this->money($totals->profit) : null,
            ], fn ($v) => $v !== null),
            'daily' => $days,
            'by_category' => $byCategory,
            'top_products' => $topProducts,
            'by_payment' => $byPayment,
        ];
    }

    /**
     * Every active product with stock in pieces and boxes, and stock value.
     *
     * @return array<string, mixed>
     */
    public function stock(bool $withCost): array
    {
        $products = Product::query()->with('category:id,name,icon')
            ->whereNull('archived_at')
            ->orderBy('category_id')->orderBy('name')->get();

        // Sold so far (net of returns): pieces and money actually received.
        $sold = CurrentShop::scope(DB::table('sale_items'), 'sale_items.shop_id')
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(qty - returned_qty) AS qty, SUM(line_total - returned_amount) AS value')
            ->get()->keyBy('product_id');
        // Received so far: every delivery counted in (Add stock and opening stock).
        $received = CurrentShop::scope(DB::table('stock_movements'), 'stock_movements.shop_id')->where('type', MovementType::GoodsIn->value)
            ->groupBy('product_id')->selectRaw('product_id, SUM(qty) AS qty')->pluck('qty', 'product_id');

        // Out on lease (taken by customers who pay in parts).
        $leased = CurrentShop::scope(DB::table('lease_items'), 'lease_items.shop_id')->groupBy('product_id')->selectRaw('product_id, SUM(qty) AS qty')->pluck('qty', 'product_id');

        // Everything else that changed the shelf: damaged, lost/found, stock counts.
        $other = CurrentShop::scope(DB::table('stock_movements'), 'stock_movements.shop_id')->whereIn('type', ['damage', 'adjustment', 'reversal'])
            ->groupBy('product_id')->selectRaw('product_id, SUM(qty) AS qty')->pluck('qty', 'product_id');

        $rows = $products->map(function (Product $p) use ($withCost, $sold, $received, $leased, $other) {
            $perBox = max(1, $p->units_per_box);
            $boxPrice = $p->box_price !== null ? (string) $p->box_price : null;
            $soldQty = (int) ($sold[$p->id]->qty ?? 0);
            $have = Pricing::split($p->stock_on_hand, $perBox);
            $gone = Pricing::split($soldQty, $perBox);

            return array_filter([
                'id' => $p->id,
                'name' => $p->name,
                'size' => $p->size,
                'sku' => $p->sku,
                'category' => $p->category?->name,
                'category_icon' => $p->category?->icon,
                'units_per_box' => $perBox,
                'selling_price' => (string) $p->selling_price,
                // A box costs the box price, or pieces × piece price when none is set.
                'box_price' => $perBox > 1 ? ($boxPrice ?? bcmul((string) $p->selling_price, (string) $perBox, 2)) : null,
                'box_price_set' => $boxPrice !== null,
                'stock_on_hand' => $p->stock_on_hand,
                'boxes' => $have['boxes'],
                'loose' => $have['loose'],
                'retail_value' => Pricing::lineTotal((string) $p->selling_price, $boxPrice, $perBox, $p->stock_on_hand),
                'received_qty' => (int) ($received[$p->id] ?? 0),
                'leased_qty' => (int) ($leased[$p->id] ?? 0),
                // Signed: damaged/lost is negative, found or counted up is positive.
                'other_qty' => (int) ($other[$p->id] ?? 0),
                // Received − sold − leased ± other = what is on the shelf.
                'tally_ok' => (int) ($received[$p->id] ?? 0) - $soldQty - (int) ($leased[$p->id] ?? 0) + (int) ($other[$p->id] ?? 0) === (int) $p->stock_on_hand,
                'sold_qty' => $soldQty,
                'sold_boxes' => $gone['boxes'],
                'sold_loose' => $gone['loose'],
                'sold_value' => $this->money($sold[$p->id]->value ?? 0),
                'reorder_level' => $p->reorder_level,
                'stock_status' => $p->stockStatus(),
                'cost_value' => $withCost && $p->cost_price !== null ? bcmul((string) $p->cost_price, (string) $p->stock_on_hand, 2) : null,
            ], fn ($v) => $v !== null);
        });

        $sum = fn (string $key) => $rows->reduce(fn (string $carry, array $r) => isset($r[$key]) ? bcadd($carry, $r[$key], 2) : $carry, '0.00');

        $byCategory = $rows->groupBy('category')->map(fn ($group, $name) => [
            'name' => $name,
            'icon' => $group->first()['category_icon'] ?? null,
            'units' => $group->sum('stock_on_hand'),
            'retail_value' => $group->reduce(fn (string $c, array $r) => bcadd($c, $r['retail_value'], 2), '0.00'),
        ])->sortByDesc(fn ($c) => (float) $c['retail_value'])->values()->all();

        return [
            'totals' => array_filter([
                'products' => $rows->count(),
                'units' => $rows->sum('stock_on_hand'),
                'retail_value' => $sum('retail_value'),
                'received_units' => $rows->sum('received_qty'),
                'leased_units' => $rows->sum('leased_qty'),
                'other_units' => $rows->sum('other_qty'),
                'tally_ok' => $rows->every(fn ($r) => $r['tally_ok']),
                'sold_units' => $rows->sum('sold_qty'),
                'sold_value' => $sum('sold_value'),
                'cost_value' => $withCost ? $sum('cost_value') : null,
                'in_stock' => $rows->where('stock_status', 'in_stock')->count(),
                'low_stock' => $rows->where('stock_status', 'low_stock')->count(),
                'out_of_stock' => $rows->where('stock_status', 'out_of_stock')->count(),
            ], fn ($v) => $v !== null),
            'by_category' => $byCategory,
            'products' => $rows->values()->all(),
        ];
    }

    private function money(mixed $value): string
    {
        return bcadd((string) ($value ?? '0'), '0', 2);
    }
}
