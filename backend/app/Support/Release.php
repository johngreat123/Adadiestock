<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Notifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The version of the app on the server, and telling every phone about it.
 *
 * The build writes `release.json` next to the API (and `version.json` in the
 * web root). On the first request after an upload the server sees a build it
 * has not announced yet and sends an "app.update" notification to everyone:
 * the phones get it live and update themselves (see UpdatePrompt).
 */
final class Release
{
    /** Overridable in tests. */
    public static ?string $file = null;

    private const CLIENT_KEY = 'shopstock:client:';

    /** @return array{version: string, built: string}|null */
    public static function current(): ?array
    {
        $files = self::$file !== null ? [self::$file] : [base_path('release.json'), base_path('../version.json')];
        foreach ($files as $f) {
            if (! is_file($f)) {
                continue;
            }
            $j = json_decode((string) @file_get_contents($f), true);
            if (is_array($j) && is_string($j['version'] ?? null) && is_string($j['built'] ?? null)) {
                return ['version' => $j['version'], 'built' => $j['built']];
            }
        }

        return null;
    }

    /** @return array{auto_update: bool, notes: string|null, announced: string|null} */
    public static function settings(): array
    {
        $s = (array) (Setting::get('release') ?? []);

        return [
            'auto_update' => (bool) ($s['auto_update'] ?? true),
            'notes' => isset($s['notes']) && $s['notes'] !== '' ? (string) $s['notes'] : null,
            'announced' => $s['announced'] ?? null,
        ];
    }

    /** @param array<string, mixed> $changes */
    public static function save(array $changes, ?int $userId = null): void
    {
        Setting::put('release', array_merge(self::settings(), $changes), $userId);
    }

    /** Called on every API request; cheap once this build is announced. */
    public static function announceIfNew(): void
    {
        $r = self::current();
        if ($r === null) {
            return;
        }
        $key = 'shopstock:release:'.md5($r['built']);
        if (Cache::get($key) === true) {
            return;
        }
        try {
            if (! Schema::hasTable('settings') || ! Schema::hasTable('app_notifications') || User::query()->doesntExist()) {
                return;
            }
            $lock = Cache::lock('shopstock:release-announce', 30);
            if (! $lock->get()) {
                return;
            }
            try {
                $s = self::settings();
                if ($s['announced'] !== $r['built']) {
                    self::save(['announced' => $r['built']]);
                    self::notifyUpdate($r['version'], $s['notes']);
                    app(ActivityLogger::class)->log('system.release', null, new: $r);
                }
                Cache::forever($key, true);
            } finally {
                $lock->release();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Tell every phone: a new version is ready, update now. */
    public static function notifyUpdate(string $version, ?string $notes = null): void
    {
        app(Notifier::class)->send(
            'app.update',
            "ShopStock {$version} is ready",
            $notes ?: 'Your app updates by itself in a moment. Your sales and stock stay as they are.',
        );
    }

    /** Ask every open app to reload its figures (no new version needed). */
    public static function refreshEveryone(): void
    {
        app(Notifier::class)->send('app.refresh', 'Screens refreshed', null, null, silent: true);
    }

    /** Remember which version of the app this user's phone runs. */
    public static function seen(User $user, string $built, string $version): void
    {
        $k = self::CLIENT_KEY.$user->id;
        $old = Cache::get($k);
        if (is_array($old) && ($old['built'] ?? null) === $built && now()->timestamp - (int) ($old['at'] ?? 0) < 300) {
            return;
        }
        Cache::put($k, ['built' => mb_substr($built, 0, 40), 'version' => mb_substr($version, 0, 20), 'at' => now()->timestamp], now()->addDays(60));
    }

    /** @return array{built: string, version: string, at: int}|null */
    public static function seenFor(int $userId): ?array
    {
        $v = Cache::get(self::CLIENT_KEY.$userId);

        return is_array($v) ? $v : null;
    }
}
