<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Key/value business settings, e.g. business_name.
 */
class Setting extends Model
{
    public const CREATED_AT = null;

    public const DEFAULTS = [
        'business_name' => 'ShopStock',
        'currency' => 'GHS',
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key): mixed
    {
        $row = static::query()->find($key);

        return $row !== null ? $row->value : (self::DEFAULTS[$key] ?? null);
    }

    /**
     * @return array<string, mixed> every setting, defaults filled in
     */
    public static function allValues(): array
    {
        $stored = static::query()->pluck('value', 'key')->all();

        return array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
    }

    public static function put(string $key, mixed $value, ?int $userId): void
    {
        $row = static::query()->firstOrNew(['key' => $key]);
        $row->value = $value;
        $row->updated_by = $userId;
        $row->save();
    }
}
