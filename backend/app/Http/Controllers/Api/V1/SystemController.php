<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditMonitor;
use App\Services\BackupService;
use App\Services\Firewall;
use App\Models\ActivityLog;
use App\Services\SecurityCheck;
use App\Services\StockLedger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Developer support screen: the owner's account, nightly-job results,
 * backups and the go-live checklist. Developer only (system.admin).
 */
class SystemController extends Controller
{
    public function __construct(
        private readonly BackupService $backups,
        private readonly AuditMonitor $audit,
        private readonly SecurityCheck $security,
        private readonly Firewall $firewall,
    ) {}

    public function status(Request $request, StockLedger $ledger): JsonResponse
    {
        $this->authorizeAdmin($request);

        return ApiResponse::ok([
            'owners' => UserResource::collection(User::query()->where('role', Role::Seller)->whereNull('removed_at')->orderBy('name')->get()),
            'audit' => $this->audit->last(),
            'stock_mismatches' => count($ledger->mismatches()),
            'pending_updates' => collect(\Illuminate\Support\Facades\File::glob(database_path('migrations/*.php')))
                ->map(fn ($f) => basename($f, '.php'))
                ->diff(\Illuminate\Support\Facades\DB::table('migrations')->pluck('migration'))->count(),
            'last_backup' => Cache::get(BackupService::LAST_RUN_KEY),
            'backups' => array_slice($this->backups->list(), 0, 10),
            'offsite_configured' => $this->backups->offsiteConfigured(),
            'checks' => $this->security->run(),
            'security' => [
                'blocked' => $this->firewall->bans(),
                'failed_logins_24h' => ActivityLog::query()->where('action', 'auth.login_failed')->where('created_at', '>=', now()->subDay())->count(),
                'lockouts_24h' => ActivityLog::query()->where('action', 'auth.locked')->where('created_at', '>=', now()->subDay())->count(),
                'recent' => ActivityLog::query()
                    ->whereIn('action', ['auth.login_failed', 'auth.locked', 'security.ip_blocked', 'security.ip_unblocked', 'auth.login', 'auth.registered', 'user.created', 'user.removed'])
                    ->latest('id')->limit(12)->get(['id', 'action', 'ip', 'new_values', 'created_at'])
                    ->map(fn (ActivityLog $l) => [
                        'action' => $l->action, 'ip' => $l->ip ?? ($l->new_values['ip'] ?? null),
                        'detail' => $l->new_values['reason'] ?? (isset($l->new_values['attempt']) ? "attempt {$l->new_values['attempt']}" : null),
                        'at' => $l->created_at?->toIso8601String(),
                    ])->all(),
            ],
            'app' => [
                'environment' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'time' => now()->toIso8601String(),
            ],
        ]);
    }

    public function auditCheck(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return ApiResponse::ok($this->audit->check());
    }

    public function backup(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        try {
            $result = $this->backups->create();
        } catch (Throwable $e) {
            Cache::forever(BackupService::LAST_RUN_KEY, ['ok' => false, 'at' => now()->toIso8601String(), 'error' => $e->getMessage()]);

            return ApiResponse::error('Backup failed: '.$e->getMessage(), 'BACKUP_FAILED', 500);
        }

        return ApiResponse::ok(array_diff_key($result, ['path' => true]), status: 201);
    }

    /**
     * After uploading a new version (hosting without a terminal): run any new
     * database changes. A backup is made first.
     */
    public function migrate(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $pending = collect(\Illuminate\Support\Facades\File::glob(database_path('migrations/*.php')))
            ->map(fn ($f) => basename($f, '.php'))
            ->diff(\Illuminate\Support\Facades\DB::table('migrations')->pluck('migration'))->values();
        if ($pending->isEmpty()) {
            return ApiResponse::ok(['ran' => [], 'message' => 'The database is up to date.']);
        }
        try {
            $this->backups->create();
        } catch (Throwable $e) {
            return ApiResponse::error('Backup before updating failed, so nothing was changed: '.$e->getMessage(), 'BACKUP_FAILED', 500);
        }
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        (new \Database\Seeders\RolesAndPermissionsSeeder)->run();

        return ApiResponse::ok(['ran' => $pending->all(), 'message' => count($pending).' database update(s) applied.']);
    }

    /** Tabs the developer may hide ('more' always stays: it holds sign-out). */
    public const TABS = ['home', 'stock', 'items', 'sales'];

    /** Look & layout for everyone (developer only). */
    public function layout(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return ApiResponse::ok(['layout' => \App\Support\Layout::current(), 'options' => \App\Support\Layout::OPTIONS, 'defaults' => \App\Support\Layout::DEFAULTS]);
    }

    public function updateLayout(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(\App\Support\Layout::rules());
        $old = \App\Support\Layout::current();
        \App\Models\Setting::put('layout', $data, $request->user()->id);
        app(\App\Services\ActivityLogger::class)->log('system.layout_changed', null, old: $old, new: $data, actor: $request->user());
        app(\App\Services\Notifier::class)->send('layout.changed', 'The app has a new look', 'Support changed how cards and text are shown.', null, [Role::Seller]);

        return ApiResponse::ok(['layout' => \App\Support\Layout::current()]);
    }

    public function access(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return ApiResponse::ok($this->accessState());
    }

    public function updateAccess(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $choices = array_map(fn (Permission $p) => $p->value, Permission::sellerChoices());
        $data = $request->validate([
            'blocked' => ['present', 'array'],
            'blocked.*' => ['string', \Illuminate\Validation\Rule::in($choices)],
            'hidden_tabs' => ['present', 'array'],
            'hidden_tabs.*' => ['string', \Illuminate\Validation\Rule::in(self::TABS)],
        ]);
        $old = $this->accessState();
        \App\Models\Setting::put('seller_blocked_permissions', array_values(array_unique($data['blocked'])), $request->user()->id);
        \App\Models\Setting::put('hidden_tabs', array_values(array_unique($data['hidden_tabs'])), $request->user()->id);
        (new \Database\Seeders\RolesAndPermissionsSeeder)->run();
        $new = $this->accessState();
        app(\App\Services\ActivityLogger::class)->log('system.access_changed', null,
            old: ['blocked' => $old['blocked'], 'hidden_tabs' => $old['hidden_tabs']],
            new: ['blocked' => $new['blocked'], 'hidden_tabs' => $new['hidden_tabs']], actor: $request->user());

        app(\App\Services\Notifier::class)->send('access.changed', 'Your access was updated', 'Support changed what you can do in the app. Some tabs or buttons may have changed.', '/', [Role::Seller]);

        return ApiResponse::ok($new);
    }

    /** @return array{choices: list<string>, blocked: list<string>, hidden_tabs: list<string>, tabs: list<string>} */
    private function accessState(): array
    {
        return [
            'choices' => array_map(fn (Permission $p) => $p->value, Permission::sellerChoices()),
            'blocked' => Permission::blockedForSeller(),
            'hidden_tabs' => array_values((array) (\App\Models\Setting::get('hidden_tabs') ?? [])),
            'tabs' => self::TABS,
        ];
    }

    public function unblock(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $ip = $request->validate(['ip' => ['required', 'ip']])['ip'];
        $this->firewall->unban($ip);

        return ApiResponse::ok(['ip' => $ip, 'blocked' => $this->firewall->bans()]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->can(Permission::SystemAdmin->value), 403);
    }
}
