<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaseItem extends Model
{
    use Concerns\BelongsToShop;

    /** Where a new row takes its shop from when no shop is signed in. */
    protected string $shopParent = 'product';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'box_price' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
