<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Shop;
use App\Models\User;
use App\Support\CurrentShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Writes hash-chained audit entries.
 *
 * hash = sha256(prev_hash + canonical JSON of the entry). The chain head row
 * is locked while writing, so concurrent writers queue up and the chain
 * never forks. When called inside a larger transaction (e.g. a sale) the
 * entry commits or rolls back together with that work.
 */
class ActivityLogger
{
    public function __construct(private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?User $actor = null,
    ): ActivityLog {
        return DB::transaction(function () use ($action, $subject, $old, $new, $actor) {
            $prevHash = DB::table('audit_chain_head')->where('id', 1)->lockForUpdate()->value('last_hash');

            $entry = [
                'user_id' => $actor?->id ?? $this->request?->user()?->id,
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'old_values' => $old,
                'new_values' => $new,
                'ip' => $this->request?->ip(),
                'user_agent' => mb_substr((string) $this->request?->userAgent(), 0, 255) ?: null,
                'created_at' => Carbon::now()->format('Y-m-d H:i:s'),
            ];

            $hash = self::hashEntry($prevHash, $entry);

            $log = new ActivityLog;
            // shop_id is kept beside the chained fields: it says whose shop it was, and is not part of the hash.
            $shop = CurrentShop::id() ?: ($subject instanceof Shop ? $subject->id : ($subject?->getAttribute('shop_id') ?: null));
            $log->forceFill($entry + ['prev_hash' => $prevHash, 'hash' => $hash, 'shop_id' => $shop])->save();

            DB::table('audit_chain_head')->where('id', 1)->update(['last_hash' => $hash]);

            return $log;
        });
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public static function hashEntry(string $prevHash, array $entry): string
    {
        return hash('sha256', $prevHash.json_encode(self::canonical($entry), JSON_UNESCAPED_UNICODE));
    }

    /**
     * Fields that make up the hash, in a fixed order, with nested keys sorted.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    public static function canonical(array $entry): array
    {
        $sort = function (mixed $v) use (&$sort): mixed {
            if (! is_array($v)) {
                return $v;
            }
            ksort($v);

            return array_map($sort, $v);
        };

        return [
            'user_id' => $entry['user_id'] !== null ? (int) $entry['user_id'] : null,
            'action' => $entry['action'],
            'subject_type' => $entry['subject_type'],
            'subject_id' => $entry['subject_id'] !== null ? (int) $entry['subject_id'] : null,
            'old_values' => $sort($entry['old_values']),
            'new_values' => $sort($entry['new_values']),
            'ip' => $entry['ip'],
            'created_at' => $entry['created_at'] instanceof \DateTimeInterface
                ? $entry['created_at']->format('Y-m-d H:i:s')
                : $entry['created_at'],
        ];
    }

    /**
     * Walk the whole chain. Returns the id of the first broken entry, or null
     * when the chain is intact. (Phase 4 schedules this daily.)
     */
    public function verifyChain(): ?int
    {
        $prev = str_repeat('0', 64);
        foreach (DB::table('activity_logs')->orderBy('id')->lazy() as $row) {
            $entry = [
                'user_id' => $row->user_id,
                'action' => $row->action,
                'subject_type' => $row->subject_type,
                'subject_id' => $row->subject_id,
                'old_values' => $row->old_values !== null ? json_decode($row->old_values, true) : null,
                'new_values' => $row->new_values !== null ? json_decode($row->new_values, true) : null,
                'ip' => $row->ip,
                'created_at' => $row->created_at,
            ];
            if ($row->prev_hash !== $prev || $row->hash !== self::hashEntry($prev, $entry)) {
                return (int) $row->id;
            }
            $prev = $row->hash;
        }

        return null;
    }
}
