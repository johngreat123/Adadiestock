<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Stock counted in on a given day. Saving it is final: the good
 * units (quantity − damaged) of every line enter stock in the same transaction.
 *
 * @property int $id
 * @property string $reference
 * @property Carbon $received_on
 * @property int $received_by
 */
class GoodsReceipt extends Model
{
    use Concerns\BelongsToShop;

    protected $fillable = ['received_on', 'notes'];

    protected function casts(): array
    {
        return ['received_on' => 'date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
