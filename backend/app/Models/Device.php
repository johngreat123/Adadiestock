<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone or tablet the app runs on (see the devices migration). */
class Device extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['installed' => 'boolean', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'lat' => 'float', 'lng' => 'float', 'accuracy_m' => 'integer', 'located_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Short code people can read out: D-0007. */
    public function code(): string
    {
        return sprintf('D-%04d', $this->id);
    }

    /** "Samsung SM-A145F · Android 14 · Chrome" */
    public function label(): string
    {
        $name = trim(($this->brand ?? '').' '.($this->model ?? '')) ?: ucfirst($this->type);
        $os = trim(($this->os ?? '').' '.($this->os_version ?? ''));

        return implode(' · ', array_filter([$name, $os, $this->browser]));
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        return [
            'id' => $this->id, 'code' => $this->code(), 'label' => $this->label(), 'type' => $this->type,
            'os' => $this->os, 'os_version' => $this->os_version, 'brand' => $this->brand, 'model' => $this->model,
            'browser' => $this->browser, 'installed' => $this->installed, 'screen' => $this->screen, 'app_version' => $this->app_version,
            'user_id' => $this->user_id, 'user_name' => $this->relationLoaded('user') ? $this->user?->name : null,
            'user_code' => $this->user_id ? sprintf('U-%04d', $this->user_id) : null,
            'first_seen_at' => $this->first_seen_at?->toIso8601String(), 'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'location' => $this->lat === null ? null : ['lat' => $this->lat, 'lng' => $this->lng, 'accuracy_m' => $this->accuracy_m, 'at' => $this->located_at?->toIso8601String()],
        ];
    }

    /** The device making this request (the X-Device-Id header), if known. */
    public static function fromRequest(?\Illuminate\Http\Request $request): ?self
    {
        $uid = $request?->header('X-Device-Id');
        if (! is_string($uid) || preg_match('/^[0-9a-f-]{36}$/i', $uid) !== 1) {
            return null;
        }

        return static::query()->where('uid', strtolower($uid))->first();
    }
}
