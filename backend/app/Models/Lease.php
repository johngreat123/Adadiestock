<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Goods given now, paid in parts (LeaseService). balance = total − paid.
 */
class Lease extends Model
{
    use Concerns\BelongsToShop;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'paid' => 'decimal:2',
            'next_due_amount' => 'decimal:2',
            'next_due_date' => 'date',
            'leased_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function balance(): string
    {
        return bcsub((string) $this->total, (string) $this->paid, 2);
    }

    public function items(): HasMany
    {
        return $this->hasMany(LeaseItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LeasePayment::class)->orderBy('paid_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
