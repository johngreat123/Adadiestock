<?php

namespace App\Http\Resources;

use App\Enums\Permission;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Product as seen by the owner and developer.
 * cost_price and margin are included ONLY for users with cost.view; for
 * everyone else the keys are absent from the JSON, not just null.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canSeeCost = (bool) $request->user()?->can(Permission::CostView->value);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'brand' => $this->brand,
            'description' => $this->description,
            'size' => $this->size,
            'unit' => $this->unit,
            'units_per_box' => $this->units_per_box,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'selling_price' => $this->selling_price,
            'box_price' => $this->box_price,
            'cost_price' => $this->when($canSeeCost, $this->cost_price),
            'margin' => $this->when($canSeeCost, fn () => $this->cost_price !== null
                ? bcsub((string) $this->selling_price, (string) $this->cost_price, 2)
                : null),
            'reorder_level' => $this->reorder_level,
            'stock_on_hand' => $this->stock_on_hand,
            'stock_status' => $this->stockStatus(),
            'is_active' => $this->is_active,
            'is_archived' => $this->isArchived(),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id, 'name' => $this->category->name,
                'icon' => $this->category->icon, 'colour' => $this->category->colour,
            ]),
            'category_id' => $this->category_id,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(
                fn (ProductImage $image) => ProductImageService::urls($image),
            )->all()),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
