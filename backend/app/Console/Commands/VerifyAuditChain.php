<?php

namespace App\Console\Commands;

use App\Services\AuditMonitor;
use Illuminate\Console\Command;

/**
 * Daily: recompute the activity-log hash chain. Any edited or deleted
 * entry breaks it from that point on.
 */
class VerifyAuditChain extends Command
{
    protected $signature = 'shopstock:verify-audit';

    protected $description = 'Check that no activity-log entry was changed or removed';

    public function handle(AuditMonitor $audit): int
    {
        $r = $audit->check();
        if ($r['ok']) {
            $this->info("Activity log intact: {$r['entries']} entries checked.");

            return self::SUCCESS;
        }
        $this->error("Activity log chain broken at entry #{$r['broken_at']}. Investigate before trusting later entries.");

        return self::FAILURE;
    }
}
