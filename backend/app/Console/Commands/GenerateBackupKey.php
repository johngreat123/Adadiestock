<?php

namespace App\Console\Commands;

use App\Support\BackupCipher;
use Illuminate\Console\Command;

/** Prints a new backup key. It is not written anywhere: copy it yourself. */
class GenerateBackupKey extends Command
{
    protected $signature = 'shopstock:backup-key';

    protected $description = 'Generate a backup encryption key for BACKUP_KEY';

    public function handle(): int
    {
        $this->line('Add this line to .env and keep a copy in your password manager:');
        $this->newLine();
        $this->info('BACKUP_KEY=base64:'.BackupCipher::generateKey());
        $this->newLine();
        $this->warn('Without this key no backup can be restored. Changing it does not re-encrypt old backups.');

        return self::SUCCESS;
    }
}
