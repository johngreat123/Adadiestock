<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Daily integrity check of the hash-chained activity log. A broken chain
 * means a row was changed or removed outside the app; it is logged as a
 * critical alert and shown on the developer's Support screen.
 */
class AuditMonitor
{
    public const LAST_RUN_KEY = 'shopstock:audit:last';

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @return array{ok: bool, broken_at: int|null, entries: int, at: string}
     */
    public function check(): array
    {
        $brokenAt = $this->logger->verifyChain();
        $result = [
            'ok' => $brokenAt === null,
            'broken_at' => $brokenAt,
            'entries' => DB::table('activity_logs')->count(),
            'at' => now()->toIso8601String(),
        ];
        Cache::forever(self::LAST_RUN_KEY, $result);

        if ($brokenAt !== null) {
            Log::critical('Activity log chain is broken', ['first_bad_entry' => $brokenAt]);
        }

        return $result;
    }

    /** @return array{ok: bool, broken_at: int|null, entries: int, at: string}|null */
    public function last(): ?array
    {
        return Cache::get(self::LAST_RUN_KEY);
    }
}
