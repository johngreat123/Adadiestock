<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    use Concerns\BelongsToShop;

    /** Where a new row takes its shop from when no shop is signed in. */
    protected string $shopParent = 'product';

    protected $fillable = ['path', 'thumb_path', 'sort_order'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
