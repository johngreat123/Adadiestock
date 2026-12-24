<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Nightly encrypted backup (database + photos), copied off the server when
 * configured. `--verify NAME` checks an existing backup instead.
 */
class BackupDatabase extends Command
{
    protected $signature = 'shopstock:backup {--verify= : Check an existing backup file instead of making one} {--list : List backups}';

    protected $description = 'Make an encrypted backup of the database and product photos';

    public function handle(BackupService $backups): int
    {
        try {
            if ($this->option('list')) {
                $this->table(['Backup', 'Size', 'Made', 'Off-site'], array_map(fn ($b) => [
                    $b['name'], number_format($b['size'] / 1024, 1).' KB', $b['created_at'], $b['offsite'] ? 'yes' : 'no',
                ], $backups->list()));

                return self::SUCCESS;
            }

            if ($name = $this->option('verify')) {
                $file = is_file($name) ? $name : $backups->find($name);
                $r = $backups->verify($file);
                if (! $r['complete']) {
                    $this->error('The database dump inside is incomplete.');

                    return self::FAILURE;
                }
                $this->info("Backup is good: {$r['tables']} tables, {$r['photos']} photos, made {$r['manifest']['created_at']}.");

                return self::SUCCESS;
            }

            $r = $backups->create();
            $this->info("Backup made: {$r['name']} (".number_format($r['size'] / 1024, 1)." KB, {$r['tables']} tables, {$r['photos']} photos).");
            $this->line($r['offsite'] ? 'Copied off the server.' : '<comment>Not copied off the server: set BACKUP_OFFSITE_PATH or BACKUP_OFFSITE_DISK.</comment>');

            return self::SUCCESS;
        } catch (Throwable $e) {
            Cache::forever(BackupService::LAST_RUN_KEY, ['ok' => false, 'at' => now()->toIso8601String(), 'error' => $e->getMessage()]);
            Log::critical('Backup failed', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
