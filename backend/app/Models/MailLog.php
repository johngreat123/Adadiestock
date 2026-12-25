<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $sender
 * @property string|null $from_address
 * @property list<string> $to
 * @property string $subject
 * @property string $status
 * @property string|null $error
 * @property int $attachments
 * @property Carbon|null $created_at
 */
class MailLog extends Model
{
    public const UPDATED_AT = null;

    /** Kept this long, then removed. */
    public const KEEP_DAYS = 90;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['to' => 'array', 'created_at' => 'datetime'];
    }

    /** Remove one entry (by id) or the whole log; returns how many went. */
    public static function clear(?int $id = null): int
    {
        return $id === null ? static::query()->delete() : static::query()->whereKey($id)->delete();
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        return [
            'id' => $this->id, 'sender' => $this->sender, 'from' => $this->from_address, 'to' => $this->to,
            'subject' => $this->subject, 'status' => $this->status, 'error' => $this->error,
            'attachments' => $this->attachments, 'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
