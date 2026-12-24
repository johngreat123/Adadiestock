<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Restore an encrypted backup. By default it restores into the app
 * database (after a typed confirmation); use --database=shopstock_drill to
 * rehearse a restore without touching live data.
 */
class RestoreBackup extends Command
{
    protected $signature = 'shopstock:restore {backup : File name in the backup folder, or a full path}
        {--database= : Restore into this database instead of the live one}
        {--no-photos : Do not write product photos back}
        {--force : Skip the confirmation (scripts only)}';

    protected $description = 'Restore the database and photos from an encrypted backup';

    public function handle(BackupService $backups): int
    {
        try {
            $file = is_file($this->argument('backup')) ? $this->argument('backup') : $backups->find($this->argument('backup'));
            $target = $this->option('database') ?: config('database.connections.'.config('database.default').'.database');

            $check = $backups->verify($file);
            $this->info("Backup made {$check['manifest']['created_at']}: {$check['tables']} tables, {$check['photos']} photos.");

            if (! $this->option('force')) {
                $this->warn("This REPLACES the data in database \"{$target}\" with the backup.");
                if ($this->ask("Type the database name ({$target}) to continue") !== $target) {
                    $this->line('Cancelled. Nothing was changed.');

                    return self::FAILURE;
                }
            }

            $r = $backups->restore($file, $target, ! $this->option('no-photos'));
            $this->info("Restored {$r['tables']} tables into \"{$r['database']}\" and {$r['photos']} photos.");
            $this->line('Next: php artisan shopstock:reconcile-stock and php artisan shopstock:verify-audit');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
