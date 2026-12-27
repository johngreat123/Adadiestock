<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeasePayment extends Model
{
    use Concerns\BelongsToShop;

    /** Where a new row takes its shop from when no shop is signed in. */
    protected string $shopParent = 'lease';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }
}
