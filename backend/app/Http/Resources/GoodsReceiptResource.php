<?php

namespace App\Http\Resources;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GoodsReceipt
 */
class GoodsReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $items = $this->relationLoaded('items') ? $this->items : null;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'received_on' => $this->received_on->toDateString(),
            'notes' => $this->notes,
            'received_by' => $this->whenLoaded('receivedBy', fn () => $this->receivedBy->name),
            'totals' => $items ? [
                'lines' => $items->count(),
                'quantity' => $items->sum('quantity'),
                'damaged' => $items->sum('damaged'),
                'good' => $items->sum(fn (GoodsReceiptItem $i) => $i->goodQty()),
            ] : null,
            'items' => $items?->map(fn (GoodsReceiptItem $i) => [
                'id' => $i->id,
                'product_id' => $i->product_id,
                'product_name' => $i->relationLoaded('product') ? $i->product->name : null,
                'product_size' => $i->relationLoaded('product') ? $i->product->size : null,
                'quantity' => $i->quantity,
                'damaged' => $i->damaged,
                'good' => $i->goodQty(),
            ])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
