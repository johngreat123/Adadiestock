<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Catalogue item. stock_on_hand is NOT fillable: it changes only through the
 * stock ledger (build step 4).
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string $sku
 * @property string|null $barcode
 * @property string $selling_price
 * @property string|null $cost_price
 * @property int $stock_on_hand
 * @property int $reorder_level
 * @property bool $is_active
 * @property Carbon|null $archived_at
 */
class Product extends Model
{
    use Concerns\BelongsToShop;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** How a product is sold, one at a time. */
    public const UNITS = ['piece', 'pack', 'bottle', 'carton', 'sachet', 'cup', 'litre', 'gallon', 'kg', 'dozen'];

    protected $fillable = [
        'category_id', 'name', 'brand', 'description', 'size', 'unit', 'units_per_box',
        'sku', 'barcode', 'selling_price', 'box_price', 'cost_price', 'reorder_level', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'box_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'stock_on_hand' => 'integer',
            'reorder_level' => 'integer',
            'units_per_box' => 'integer',
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(ProductPriceHistory::class)->latest('id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function receiptItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * A product with any recorded history must be archived, never deleted,
     * so the ledger, goods receipts, sales and price history stay complete.
     */
    public function hasHistory(): bool
    {
        return $this->movements()->exists()
            || $this->receiptItems()->exists()
            || $this->saleItems()->exists()
            || $this->priceHistory()->exists();
    }

    /**
     * Stock pill status used by the Items grid and Stock Status donut.
     */
    public function stockStatus(): string
    {
        return match (true) {
            $this->stock_on_hand <= 0 => 'out_of_stock',
            $this->stock_on_hand <= $this->reorder_level => 'low_stock',
            default => 'in_stock',
        };
    }
}
