<?php

namespace App\Http\Middleware;

use App\Models\Device;
use App\Services\ActivityLogger;
use App\Services\BackupService;
use App\Support\MailSettings;
use App\Support\Release;
use Closure;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * After a new version is uploaded (cPanel, no terminal), its database
 * changes (new tables, new columns) run by themselves on the first request:
 * a backup first, one request at a time, then the migrations and the
 * permissions. Also called by the update pop-up and when a query finds a
 * table or column missing.
 *
 * Cheap on every other request: the list of migration files is hashed and
 * remembered once the database matches it.
 */
class EnsureDatabaseUpToDate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('testing') && ! app()->runningInConsole()) {
            self::update();
            MailSettings::applyShipped();
            Release::announceIfNew();
        }

        $response = $next($request);

        // Which device is in use and when it was last seen (at most every 5 minutes).
        $uid = $request->header('X-Device-Id');
        if (is_string($uid) && $uid !== '' && ($who = $request->user()) !== null && Cache::add('shopstock:device-seen:'.md5($uid), 1, 300)) {
            try {
                Device::query()->where('uid', strtolower($uid))
                    ->update(['last_seen_at' => now(), 'user_id' => $who->id, 'ip' => $request->ip()]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Which version of the app each phone runs (shown to the developer).
        $built = $request->header('X-App-Build');
        if (is_string($built) && $built !== '' && ($user = $request->user()) !== null) {
            try {
                Release::seen($user, $built, (string) $request->header('X-App-Version', ''));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $response;
    }

    /**
     * @param  bool  $force  check again even if this version was marked up to date
     * @return array{ok: bool, ran: list<string>, pending: list<string>, error?: string}
     */
    public static function update(bool $force = false): array
    {
        $files = File::glob(database_path('migrations/*.php')) ?: [];
        $key = 'shopstock:schema:'.md5(implode('|', array_map('basename', $files)));
        if (! $force && Cache::get($key) === true) {
            return ['ok' => true, 'ran' => [], 'pending' => []];
        }
        try {
            if (! Schema::hasTable('migrations')) {
                return ['ok' => true, 'ran' => [], 'pending' => []]; // new install: sign-up sets it up
            }
            $pending = self::pending($files);
            if ($pending === []) {
                Cache::forever($key, true);

                return ['ok' => true, 'ran' => [], 'pending' => []];
            }
            $lock = Cache::lock('shopstock:auto-migrate', 300);
            if (! $lock->block(60)) {
                return ['ok' => false, 'ran' => [], 'pending' => $pending, 'error' => 'Another update is still running.'];
            }
            try {
                $pending = self::pending($files); // someone may have finished meanwhile
                if ($pending !== []) {
                    try {
                        app(BackupService::class)->create();
                    } catch (Throwable $e) {
                        Log::warning('Backup before automatic database update failed: '.$e->getMessage());
                    }
                    Artisan::call('migrate', ['--force' => true]);
                    (new RolesAndPermissionsSeeder)->run();
                    app(ActivityLogger::class)->log('system.auto_migrated', null, new: ['ran' => $pending]);
                }
                $left = self::pending($files);
                if ($left === []) {
                    Cache::forever($key, true);
                }

                return ['ok' => $left === [], 'ran' => array_values(array_diff($pending, $left)), 'pending' => $left]
                    + ($left === [] ? [] : ['error' => 'Some updates did not run: '.implode(', ', $left)]);
            } finally {
                $lock->release();
            }
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'ran' => [], 'pending' => [], 'error' => mb_substr($e->getMessage(), 0, 200)];
        }
    }

    /**
     * @param  list<string>  $files
     * @return list<string>
     */
    private static function pending(array $files): array
    {
        return collect($files)->map(fn ($f) => basename($f, '.php'))
            ->diff(DB::table('migrations')->pluck('migration'))->values()->all();
    }
}
