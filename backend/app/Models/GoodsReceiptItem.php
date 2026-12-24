<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product line on a goods receipt. Good units = quantity − damaged.
 *
 * @property int $id
 * @property int $goods_receipt_id
 * @property int $product_id
 * @property int $quantity
 * @property int $damaged
 */
class GoodsReceiptItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'quantity', 'damaged'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'damaged' => 'integer'];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function goodQty(): int
    {
        return $this->quantity - $this->damaged;
    }
}
