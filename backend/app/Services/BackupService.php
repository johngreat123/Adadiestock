<?php

namespace App\Services;

use App\Support\BackupCipher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Encrypted backups of everything needed to rebuild the shop:
 * the whole database (with triggers) and the product photos.
 *
 *   shopstock-YYYYMMDD-HHMMSS.ssbk = encrypt( zip{ database.sql.gz, photos/…, manifest.json } )
 *
 * A copy goes to the local backup folder and, when configured, off the
 * server (a synced folder or a filesystem disk). Old copies are pruned.
 */
class BackupService
{
    public const EXTENSION = 'ssbk';

    public const LAST_RUN_KEY = 'shopstock:backup:last';

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @return array{name: string, path: string, size: int, offsite: bool, tables: int, photos: int}
     */
    public function create(): array
    {
        $cipher = BackupCipher::fromConfig();
        $dir = $this->localPath();
        File::ensureDirectoryExists($dir, 0700);

        $name = 'shopstock-'.now()->format('Ymd-His').'.'.self::EXTENSION;
        $work = $this->workDir();
        try {
            $sqlGz = "{$work}/database.sql.gz";
            $this->dumpDatabase($sqlGz);
            $tables = $this->countTables($sqlGz);

            $zipPath = "{$work}/backup.zip";
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create the backup archive.');
            }
            $zip->addFile($sqlGz, 'database.sql.gz');
            $photos = 0;
            $disk = Storage::disk('local');
            foreach ($disk->allFiles('products') as $file) {
                $zip->addFile($disk->path($file), 'photos/'.$file);
                $photos++;
            }
            $zip->addFromString('manifest.json', json_encode([
                'app' => 'ShopStock',
                'created_at' => now()->toIso8601String(),
                'database' => $this->db('database'),
                'tables' => $tables,
                'photos' => $photos,
            ], JSON_PRETTY_PRINT));
            $zip->close();

            $target = "{$dir}/{$name}";
            $cipher->encryptFile($zipPath, $target);
            @chmod($target, 0600);
        } finally {
            File::deleteDirectory($work);
        }

        $offsite = $this->copyOffsite($target, $name);
        $this->prune();

        $result = ['name' => $name, 'path' => $target, 'size' => (int) filesize($target), 'offsite' => $offsite, 'tables' => $tables, 'photos' => $photos];
        Cache::forever(self::LAST_RUN_KEY, ['ok' => true, 'at' => now()->toIso8601String()] + array_diff_key($result, ['path' => true]));
        $this->logger->log('backup.created', new: ['name' => $name, 'size' => $result['size'], 'offsite' => $offsite, 'photos' => $photos]);

        return $result;
    }

    /**
     * Decrypt and check a backup without touching the database.
     *
     * @return array{manifest: array<string, mixed>, tables: int, photos: int, complete: bool}
     */
    public function verify(string $file): array
    {
        $work = $this->workDir();
        try {
            $zip = $this->open($file, $work);
            $sqlGz = "{$work}/database.sql.gz";
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true) ?: [];
            $photos = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $photos += str_starts_with((string) $zip->getNameIndex($i), 'photos/') ? 1 : 0;
            }
            $zip->extractTo($work, 'database.sql.gz');
            $zip->close();

            return [
                'manifest' => $manifest,
                'tables' => $this->countTables($sqlGz),
                'photos' => $photos,
                'complete' => $this->dumpCompleted($sqlGz),
            ];
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Restore a backup into $database (default: the app database). Tables in
     * the backup are dropped and recreated; photos are written back.
     *
     * @return array{database: string, tables: int, photos: int}
     */
    public function restore(string $file, ?string $database = null, bool $withPhotos = true): array
    {
        $database ??= $this->db('database');
        if (! preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            throw new RuntimeException('Invalid database name.');
        }

        $work = $this->workDir();
        try {
            $zip = $this->open($file, $work);
            $zip->extractTo($work);
            $zip->close();
            $sqlGz = "{$work}/database.sql.gz";
            if (! $this->dumpCompleted($sqlGz)) {
                throw new RuntimeException('The database dump in this backup is incomplete.');
            }

            $this->importSql($sqlGz, $database);

            $photos = 0;
            if ($withPhotos && is_dir("{$work}/photos")) {
                $disk = Storage::disk('local');
                foreach (File::allFiles("{$work}/photos") as $photo) {
                    $disk->put($photo->getRelativePathname(), File::get($photo->getPathname()));
                    $photos++;
                }
            }

            return ['database' => $database, 'tables' => $this->countTables($sqlGz), 'photos' => $photos];
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * @return list<array{name: string, size: int, created_at: string, offsite: bool}>
     */
    public function list(): array
    {
        $offsite = array_flip($this->offsiteNames());

        return collect(File::glob($this->localPath().'/*.'.self::EXTENSION) ?: [])
            ->sortDesc()->values()
            ->map(fn (string $path) => [
                'name' => basename($path),
                'size' => (int) filesize($path),
                'created_at' => date(DATE_ATOM, (int) filemtime($path)),
                'offsite' => isset($offsite[basename($path)]),
            ])->all();
    }

    /** Full path of a local backup by file name (no path traversal). */
    public function find(string $name): string
    {
        $path = $this->localPath().'/'.basename($name);
        if (! is_file($path)) {
            throw new RuntimeException("Backup not found: {$name}");
        }

        return $path;
    }

    public function offsiteConfigured(): bool
    {
        return filled(config('shopstock.backup.offsite_path')) || filled(config('shopstock.backup.offsite_disk'));
    }

    private function prune(): void
    {
        $keep = max(1, (int) config('shopstock.backup.keep', 30));
        $local = collect(File::glob($this->localPath().'/*.'.self::EXTENSION) ?: [])->sortDesc()->values();
        $local->slice($keep)->each(fn ($p) => File::delete($p));

        if ($path = config('shopstock.backup.offsite_path')) {
            collect(File::glob(rtrim($path, '/').'/*.'.self::EXTENSION) ?: [])->sortDesc()->values()->slice($keep)->each(fn ($p) => File::delete($p));
        }
        if ($disk = config('shopstock.backup.offsite_disk')) {
            $files = collect(Storage::disk($disk)->files('shopstock'))->filter(fn ($f) => str_ends_with($f, '.'.self::EXTENSION))->sortDesc()->values();
            $files->slice($keep)->each(fn ($f) => Storage::disk($disk)->delete($f));
        }
    }

    private function copyOffsite(string $file, string $name): bool
    {
        $copied = false;
        if ($path = config('shopstock.backup.offsite_path')) {
            File::ensureDirectoryExists($path, 0700);
            File::copy($file, rtrim($path, '/')."/{$name}");
            $copied = true;
        }
        if ($disk = config('shopstock.backup.offsite_disk')) {
            $stream = fopen($file, 'rb');
            Storage::disk($disk)->writeStream("shopstock/{$name}", $stream);
            is_resource($stream) && fclose($stream);
            $copied = true;
        }

        return $copied;
    }

    /** @return list<string> */
    private function offsiteNames(): array
    {
        $names = [];
        if ($path = config('shopstock.backup.offsite_path')) {
            $names = array_map('basename', File::glob(rtrim($path, '/').'/*.'.self::EXTENSION) ?: []);
        }
        if ($disk = config('shopstock.backup.offsite_disk')) {
            try {
                $names = [...$names, ...array_map('basename', Storage::disk($disk)->files('shopstock'))];
            } catch (\Throwable) {
                // Off-site disk unreachable: shown as "not copied".
            }
        }

        return $names;
    }

    private function open(string $file, string $work): ZipArchive
    {
        $zipPath = "{$work}/backup.zip";
        BackupCipher::fromConfig()->decryptFile($file, $zipPath);
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true || $zip->locateName('database.sql.gz') === false) {
            throw new RuntimeException('The backup archive is damaged.');
        }

        return $zip;
    }

    private function dumpDatabase(string $target): void
    {
        $method = (string) config('shopstock.backup.method', 'auto');
        if ($method === 'php' || ($method === 'auto' && ! $this->mysqldumpAvailable())) {
            $this->dumpWithPhp($target);

            return;
        }
        $this->dumpWithMysqldump($target);
    }

    /** Shared hosting often blocks running programs; then the PHP dumper is used. */
    private function mysqldumpAvailable(): bool
    {
        if (! function_exists('proc_open') || in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
            return false;
        }
        try {
            return Process::timeout(15)->run([config('shopstock.backup.mysqldump'), '--version'])->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Pure-PHP dump: tables, rows (one INSERT line per 200 rows) and
     * triggers (without DEFINER, so it restores under any database user).
     */
    private function dumpWithPhp(string $target): void
    {
        $pdo = DB::connection()->getPdo();
        $gz = gzopen($target, 'wb6');
        $w = fn (string $sql) => gzwrite($gz, $sql);
        $w("-- ShopStock PHP dump\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = array_map(fn ($r) => array_values((array) $r)[0], DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
        foreach ($tables as $table) {
            $create = (array) DB::selectOne("SHOW CREATE TABLE `{$table}`");
            $w("DROP TABLE IF EXISTS `{$table}`;\n".$create['Create Table'].";\n");
            $rows = $pdo->query("SELECT * FROM `{$table}`", \PDO::FETCH_NUM);
            $batch = [];
            foreach ($rows as $row) {
                $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                if (count($batch) === 200) {
                    $w("INSERT INTO `{$table}` VALUES ".implode(',', $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $w("INSERT INTO `{$table}` VALUES ".implode(',', $batch).";\n");
            }
            $w("\n");
        }

        foreach (DB::select('SHOW TRIGGERS') as $trigger) {
            $name = ((array) $trigger)['Trigger'];
            $sql = ((array) DB::selectOne("SHOW CREATE TRIGGER `{$name}`"))['SQL Original Statement'];
            $sql = preg_replace('/\s+DEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $sql);
            $w("DROP TRIGGER IF EXISTS `{$name}`;\nDELIMITER ;;\n{$sql};;\nDELIMITER ;\n");
        }
        $w("SET FOREIGN_KEY_CHECKS=1;\n-- Dump completed on ".now()->toDateTimeString()."\n");
        gzclose($gz);
    }

    /**
     * Run a dump (from mysqldump or the PHP dumper) through PDO on its own
     * connection: understands DELIMITER blocks and drops DEFINER clauses.
     */
    private function importSql(string $sqlGz, string $database): void
    {
        $cfg = config('database.connections.'.config('database.default'));
        $dsn = isset($cfg['unix_socket']) && $cfg['unix_socket'] !== ''
            ? "mysql:unix_socket={$cfg['unix_socket']};charset=utf8mb4"
            : "mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4";
        $pdo = new \PDO($dsn, $cfg['username'], $cfg['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        if ($database !== $cfg['database']) {
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
        $pdo->exec("USE `{$database}`");
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

        $delimiter = ';';
        $buffer = '';
        $gz = gzopen($sqlGz, 'rb');
        try {
            while (($line = gzgets($gz, 16 << 20)) !== false) {
                $trimmed = rtrim($line, "\r\n");
                if ($buffer === '' && (trim($trimmed) === '' || str_starts_with(ltrim($trimmed), '-- '))) {
                    continue;
                }
                if ($buffer === '' && preg_match('/^DELIMITER\s+(\S+)/i', trim($trimmed), $m)) {
                    $delimiter = $m[1];

                    continue;
                }
                $buffer .= $trimmed."\n";
                if (str_ends_with(rtrim($trimmed), $delimiter)) {
                    $sql = substr(rtrim($buffer), 0, -strlen($delimiter));
                    $sql = preg_replace(['/\/\*!50017 DEFINER=[^*]*\*\/\s*/', '/\s+DEFINER\s*=\s*`[^`]*`@`[^`]*`/i'], ['', ''], $sql);
                    if (trim($sql) !== '') {
                        $pdo->exec($sql);
                    }
                    $buffer = '';
                }
            }
        } finally {
            gzclose($gz);
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function dumpWithMysqldump(string $target): void
    {
        $gz = gzopen($target, 'wb6');
        $error = '';
        $result = Process::timeout(900)
            ->env($this->clientEnv())
            ->run([
                config('shopstock.backup.mysqldump'),
                '--host='.$this->db('host'), '--port='.$this->db('port'), '--user='.$this->db('username'),
                '--single-transaction', '--quick', '--routines', '--triggers', '--events',
                '--hex-blob', '--no-tablespaces', '--default-character-set=utf8mb4',
                $this->db('database'),
            ], function (string $type, string $output) use ($gz, &$error) {
                $type === 'out' ? gzwrite($gz, $output) : $error .= $output;
            });
        gzclose($gz);

        if (! $result->successful()) {
            throw new RuntimeException('Database dump failed: '.trim($error ?: $result->errorOutput()));
        }
        if (! $this->dumpCompleted($target)) {
            throw new RuntimeException('Database dump is incomplete.');
        }
    }

    private function dumpCompleted(string $sqlGz): bool
    {
        $tail = '';
        $gz = gzopen($sqlGz, 'rb');
        while (! gzeof($gz)) {
            $tail = substr($tail.gzread($gz, 65536), -512);
        }
        gzclose($gz);

        return str_contains($tail, '-- Dump completed');
    }

    private function countTables(string $sqlGz): int
    {
        $count = 0;
        $gz = gzopen($sqlGz, 'rb');
        while (($line = gzgets($gz, 1 << 20)) !== false) {
            if (str_starts_with($line, 'CREATE TABLE ')) {
                $count++;
            }
        }
        gzclose($gz);

        return $count;
    }

    /** @return array<string, string> */
    private function clientEnv(): array
    {
        // The password goes in the environment, never on the command line.
        return ['MYSQL_PWD' => (string) $this->db('password')];
    }

    private function db(string $key): mixed
    {
        return config('database.connections.'.config('database.default').'.'.$key);
    }

    private function localPath(): string
    {
        return rtrim((string) config('shopstock.backup.local_path'), '/');
    }

    private function workDir(): string
    {
        $dir = storage_path('app/backup-work/'.Str::random(16));
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }
}
