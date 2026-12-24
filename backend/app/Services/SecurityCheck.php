<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * The go-live checklist as code. Each check says whether it passes and what
 * to change if it does not. Used by `shopstock:security-check` and the
 * developer's Support screen.
 */
class SecurityCheck
{
    public function __construct(private readonly BackupService $backups, private readonly AuditMonitor $audit) {}

    /**
     * @return list<array{key: string, label: string, ok: bool, fix: string}>
     */
    public function run(): array
    {
        $origins = (array) config('cors.allowed_origins', []);
        $backupKey = (string) config('shopstock.backup.key');
        $decoded = $backupKey !== '' ? base64_decode(preg_replace('/^base64:/', '', $backupKey), true) : false;
        $lastBackup = Cache::get(BackupService::LAST_RUN_KEY);
        $lastAudit = $this->audit->last();
        $recent = fn (?array $run) => $run !== null && Carbon::parse($run['at'])->greaterThan(now()->subHours(26));
        $dbPassword = (string) config('database.connections.'.config('database.default').'.password');

        return [
            $this->item('env', 'Running in production mode', app()->isProduction(), 'Set APP_ENV=production'),
            $this->item('debug', 'Debug mode is off', ! config('app.debug'), 'Set APP_DEBUG=false (debug pages reveal secrets)'),
            $this->item('app_key', 'App key is set', filled(config('app.key')), 'Run php artisan key:generate'),
            $this->item('https', 'Site address uses HTTPS', str_starts_with((string) config('app.url'), 'https://'), 'Set APP_URL=https://your-domain and install a certificate'),
            $this->item('cors', 'Only your app may call the API', $origins !== [] && ! in_array('*', $origins, true), 'Set CORS_ALLOWED_ORIGINS=https://your-domain'),
            $this->item('db_password', 'Database has a password', $dbPassword !== '', 'Create a database user with a strong password (not root)'),
            $this->item('demo_password', 'No account uses the demo password', ! $this->demoPasswordInUse(), 'Change the password of every demo account (or reset it)'),
            $this->item('token_expiry', 'Sign-ins expire', (int) config('sanctum.expiration') > 0, 'Set SANCTUM_EXPIRATION (minutes), e.g. 720'),
            $this->item('backup_key', 'Backup encryption key is set', $decoded !== false && strlen($decoded) === 32, 'Run php artisan shopstock:backup-key and keep a copy off the server'),
            $this->item('offsite', 'Backups are copied off the server', $this->backups->offsiteConfigured(), 'Set BACKUP_OFFSITE_PATH (a synced folder) or BACKUP_OFFSITE_DISK'),
            $this->item('backup_recent', 'A backup ran in the last day', $recent($lastBackup), 'Start the scheduler (cron: * * * * * php artisan schedule:run)'),
            $this->item('audit_recent', 'Activity log checked in the last day', $recent($lastAudit) && ($lastAudit['ok'] ?? false), 'Start the scheduler, or run php artisan shopstock:verify-audit'),
        ];
    }

    private function demoPasswordInUse(): bool
    {
        $demo = (string) config('shopstock.demo_password');

        return User::query()->get(['id', 'password'])->contains(fn (User $u) => Hash::check($demo, $u->password));
    }

    /** @return array{key: string, label: string, ok: bool, fix: string} */
    private function item(string $key, string $label, bool $ok, string $fix): array
    {
        return compact('key', 'label', 'ok', 'fix');
    }
}
