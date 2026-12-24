<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $title
 * @property string|null $body
 * @property string|null $link
 * @property \Illuminate\Support\Carbon|null $read_at
 * @property \Illuminate\Support\Carbon $created_at
 */
class AppNotification extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'device_id', 'type', 'title', 'body', 'link'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'id' => $this->id, 'type' => $this->type, 'title' => $this->title, 'body' => $this->body,
            'link' => $this->link, 'read' => $this->read_at !== null, 'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
