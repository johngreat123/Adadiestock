<?php

namespace App\Http\Resources;

use App\Enums\Permission;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sale with lines. unit_cost and profit appear ONLY for users with cost.view.
 *
 * @mixin Sale
 */
class SaleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canSeeCost = (bool) $request->user()?->can(Permission::CostView->value);
        $items = $this->relationLoaded('items') ? $this->items : null;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'idempotency_key' => $this->idempotency_key,
            'payment_method' => $this->payment_method->value,
            'payment_label' => $this->payment_method->label(),
            'momo_ref' => $this->momo_ref,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'total' => $this->total,
            'status' => $this->status,
            'sold_at' => $this->sold_at->toIso8601String(),
            'sold_by' => $this->whenLoaded('seller', fn () => $this->seller->name),
            'items_count' => $items?->sum('qty'),
            'profit' => $this->when($canSeeCost && $items !== null, fn () => $items->reduce(
                fn (string $sum, SaleItem $i) => $i->unit_cost === null ? $sum
                    : bcadd($sum, bcsub(bcsub((string) $i->line_total, (string) $i->returned_amount, 2), bcmul((string) $i->unit_cost, (string) ($i->qty - $i->returned_qty), 2), 2), 2),
                '0.00',
            )),
            'items' => $items?->map(fn (SaleItem $i) => array_filter([
                'id' => $i->id,
                'product_id' => $i->product_id,
                'name' => $i->relationLoaded('product') ? $i->product->name : null,
                'size' => $i->relationLoaded('product') ? $i->product->size : null,
                'qty' => $i->qty,
                'units_per_box' => $i->units_per_box,
                'boxes' => intdiv($i->qty, max(1, $i->units_per_box)),
                'loose' => $i->qty % max(1, $i->units_per_box),
                'unit_price' => $i->unit_price,
                'box_price' => $i->box_price,
                'returned_amount' => $i->returned_amount,
                'line_total' => $i->line_total,
                'returned_qty' => $i->returned_qty,
                'unit_cost' => $canSeeCost ? $i->unit_cost : '__hidden__',
            ], fn ($v) => $v !== '__hidden__'))->values()->all(),
        ];
    }
}
