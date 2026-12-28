<?php

namespace App\Models;

use App\Support\StarterCategories;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One person's shop: its own products, stock, sales and reports. Nobody
 * else sees them. The developer can hide a shop (its people cannot open it
 * until it is shown again) or remove it with everything in it.
 *
 * @property int $id
 * @property string $name
 * @property int|null $owner_id
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 */
class Shop extends Model
{
    protected $fillable = ['name', 'owner_id'];

    protected static function booted(): void
    {
        // Every new shop starts with the developer's ready-made categories.
        static::created(function (self $shop) {
            if (config('shopstock.shops.starter_categories', true)) {
                StarterCategories::addTo($shop);
            }
        });
    }

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /** @return array{id: int, name: string, hidden: bool, hidden_reason: string|null} */
    public function summary(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'hidden' => $this->isHidden(), 'hidden_reason' => $this->hidden_reason];
    }
}
