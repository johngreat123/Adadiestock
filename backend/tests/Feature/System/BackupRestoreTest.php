<?php

use App\Models\ActivityLog;
use App\Services\BackupService;
use App\Support\BackupCipher;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/*
| Real mysqldump / mysql round trip. The dump runs on its own connection, so
| it sees the migrated schema (committed) but not this test's open
| transaction — enough to prove that tables, triggers and photos survive.
*/
beforeEach(function () {
    $dump = config('shopstock.backup.mysqldump');
    if (! is_executable($dump) && Process::run(['which', $dump])->failed()) {
        $this->markTestSkipped('mysqldump is not available.');
    }
    $this->dir = sys_get_temp_dir().'/shopstock-backups-'.bin2hex(random_bytes(4));
    config([
        'shopstock.backup.key' => BackupCipher::generateKey(),
        'shopstock.backup.local_path' => $this->dir.'/local',
        'shopstock.backup.offsite_path' => $this->dir.'/offsite',
        'shopstock.backup.offsite_disk' => null,
        'shopstock.backup.keep' => 2,
    ]);
    Storage::fake('local');
});

afterEach(function () {
    File::deleteDirectory($this->dir);
    Process::env(['MYSQL_PWD' => (string) config('database.connections.'.config('database.default').'.password')])
        ->run([config('shopstock.backup.mysql'), '--host='.config('database.connections.'.config('database.default').'.host'),
            '--user='.config('database.connections.'.config('database.default').'.username'), '-e', 'DROP DATABASE IF EXISTS shopstock_restore_test']);
});

it('makes an encrypted backup with photos, copies it off-site and keeps only the newest', function () {
    Storage::disk('local')->put('products/1/a.webp', 'photo-bytes');
    $backups = app(BackupService::class);

    $first = $backups->create();

    expect($first['offsite'])->toBeTrue()
        ->and($first['tables'])->toBeGreaterThan(20)
        ->and($first['photos'])->toBe(1)
        ->and(file_exists($this->dir.'/offsite/'.$first['name']))->toBeTrue()
        ->and(file_get_contents($first['path']))->not->toContain('CREATE TABLE')
        ->and(ActivityLog::query()->where('action', 'backup.created')->exists())->toBeTrue();

    $check = $backups->verify($first['path']);
    expect($check['complete'])->toBeTrue()->and($check['photos'])->toBe(1)->and($check['manifest']['app'])->toBe('ShopStock');

    foreach (range(1, 2) as $_) {
        $this->travel(1)->seconds();
        $backups->create();
    }
    expect($backups->list())->toHaveCount(2)
        ->and(File::glob($this->dir.'/offsite/*.ssbk'))->toHaveCount(2)
        ->and(collect($backups->list())->pluck('name'))->not->toContain($first['name']);
});

it('restores a backup into another database with its triggers and photos', function () {
    Storage::disk('local')->put('products/7/b.webp', 'photo-7');
    $backups = app(BackupService::class);
    $made = $backups->create();
    Storage::disk('local')->delete('products/7/b.webp');

    $r = $backups->restore($made['path'], 'shopstock_restore_test');

    $db = config('database.connections.'.config('database.default'));
    $triggers = Process::env(['MYSQL_PWD' => (string) $db['password']])->run([
        config('shopstock.backup.mysql'), '--host='.$db['host'], '--user='.$db['username'], '-N', '-e',
        "SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = 'shopstock_restore_test'",
    ])->output();

    expect($r['tables'])->toBe($made['tables'])
        ->and((int) trim($triggers))->toBeGreaterThanOrEqual(6)
        ->and(Storage::disk('local')->get('products/7/b.webp'))->toBe('photo-7');
});

it('restores from the command line only after typing the database name', function () {
    $made = app(BackupService::class)->create();

    $this->artisan('shopstock:restore', ['backup' => $made['name'], '--database' => 'shopstock_restore_test'])
        ->expectsQuestion('Type the database name (shopstock_restore_test) to continue', 'no')
        ->expectsOutputToContain('Cancelled')
        ->assertFailed();
});

it('refuses a backup file name that tries to leave the backup folder', function () {
    expect(fn () => app(BackupService::class)->find('../../.env'))->toThrow(RuntimeException::class, 'Backup not found');
});

it('backs up and restores without mysqldump, as on shared hosting', function () {
    config(['shopstock.backup.method' => 'php', 'shopstock.backup.mysqldump' => '/nonexistent/mysqldump']);
    $owner = \App\Models\User::factory()->seller()->create(['name' => "O'Brien \"Ama\"\nMensah"]);
    $backups = app(BackupService::class);

    $made = $backups->create();
    expect($backups->verify($made['path'])['complete'])->toBeTrue();

    $r = $backups->restore($made['path'], 'shopstock_restore_test', withPhotos: false);

    $cfg = config('database.connections.'.config('database.default'));
    $pdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4", $cfg['username'], $cfg['password']);
    $name = $pdo->query("SELECT name FROM shopstock_restore_test.users WHERE id = {$owner->id}")->fetchColumn();
    $triggers = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = 'shopstock_restore_test'")->fetchColumn();
    expect($r['tables'])->toBeGreaterThan(20)
        ->and($name)->toBe("O'Brien \"Ama\"\nMensah")
        ->and($triggers)->toBeGreaterThanOrEqual(6);
});
