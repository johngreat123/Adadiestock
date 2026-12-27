<?php

namespace App\Models\Concerns;

use App\Models\Shop;
use App\Support\CurrentShop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A row that belongs to one shop. Queries see only the current shop's rows,
 * and new rows are stamped with it (or with their parent's shop, e.g. a
 * sale line takes its sale's shop).
 *
 * @property int|null $shop_id
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope('shop', function (Builder $query) {
            if (CurrentShop::active()) {
                $query->where($query->getModel()->qualifyColumn('shop_id'), CurrentShop::id());
            }
        });

        static::creating(function (self $model) {
            if ($model->shop_id) {
                return;
            }
            if (CurrentShop::id()) {
                $model->shop_id = CurrentShop::id();

                return;
            }
            // No shop in this request (a job or a test): take the parent's.
            $parent = property_exists($model, 'shopParent') ? $model->shopParent : null;
            if ($parent !== null && ($owner = $model->{$parent}()->withoutGlobalScope('shop')->first())) {
                $model->shop_id = $owner->shop_id;
            }
        });
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
