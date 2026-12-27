<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only record of every selling/cost price change.
 */
class ProductPriceHistory extends Model
{
    use Concerns\BelongsToShop;

    /** Where a new row takes its shop from when no shop is signed in. */
    protected string $shopParent = 'product';

    public const UPDATED_AT = null;

    protected $table = 'product_price_history';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['old_price' => 'decimal:2', 'new_price' => 'decimal:2', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Price history is append-only.'));
        static::deleting(fn () => throw new LogicException('Price history is append-only.'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
