<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stock correction with a mandatory reason. qty is signed (−3 = three
 * fewer). Applied immediately; never edited afterwards.
 *
 * @property int $id
 * @property int $product_id
 * @property string $type
 * @property int $qty
 */
class StockAdjustment extends Model
{
    use Concerns\BelongsToShop;

    /** Where a new row takes its shop from when no shop is signed in. */
    protected string $shopParent = 'product';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
