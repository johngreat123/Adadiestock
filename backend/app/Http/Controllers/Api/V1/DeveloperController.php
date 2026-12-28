<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Categories\CategoryRequest;
use App\Models\AppNotification;
use App\Models\MailLog;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ActivityLogger;
use App\Services\BackupService;
use App\Services\MailCenter;
use App\Services\Notifier;
use App\Services\StockAdjustmentService;
use App\Support\ApiResponse;
use App\Support\MailSettings;
use App\Support\Release;
use App\Support\StarterCategories;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Developer-only tools (system.admin): the shop at a glance, email
 * settings and news, backup download, and the danger zone (clear stock,
 * delete products, empty the shop). Every danger action needs the
 * developer's password and the word CLEAR, makes a backup first, and is
 * written to the activity log.
 */
class DeveloperController extends Controller
{
    public const DANGER_ACTIONS = ['zero_stock', 'delete_products', 'clear_sales', 'empty_all'];

    public function shop(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return ApiResponse::ok([
            'name' => ($n = Shop::query()->count()).($n === 1 ? ' shop' : ' shops'),
            'shops' => $n,
            'owners' => User::query()->where('role', '!=', Role::Developer->value)->whereNull('removed_at')->orderBy('name')->get()
                ->map(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone,
                    'active' => (bool) $u->is_active, 'pending' => $u->isPending(), 'last_login_at' => $u->last_login_at?->toIso8601String(),
                ])->values(),
            'counts' => [
                'products' => Product::query()->count(),
                'pieces' => (int) Product::query()->sum('stock_on_hand'),
                'categories' => DB::table('categories')->count(),
                'sales' => DB::table('sales')->count(),
                'deliveries' => DB::table('goods_receipts')->count(),
                'sales_value' => (string) DB::table('sales')->sum('total'),
            ],
        ]);
    }

    /* ---------------------------- Email ---------------------------- */

    public function mail(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return ApiResponse::ok($this->mailState());
    }

    public function updateMail(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'encryption' => ['nullable', 'in:ssl,tls,none'],
            'from_name' => ['nullable', 'string', 'max:80'],
            'account_address' => ['nullable', 'email:filter', 'max:190'],
            'account_password' => ['nullable', 'string', 'max:190'],
            'info_address' => ['nullable', 'email:filter', 'max:190'],
            'info_password' => ['nullable', 'string', 'max:190'],
            'events' => ['nullable', 'array'],
            'events.*' => ['boolean'],
            'relay_host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'relay_port' => ['nullable', 'integer', 'between:1,65535'],
            'relay_encryption' => ['nullable', 'in:ssl,tls'],
            'relay_username' => ['nullable', 'string', 'max:190'],
            'relay_password' => ['nullable', 'string', 'max:300'],
            'relay_off' => ['sometimes', 'boolean'],
        ]);
        if ($refused = MailSettings::refused($data)) {
            throw ValidationException::withMessages($refused);
        }
        MailSettings::save($data, $request->user()->id);
        $logger->log('system.mail_changed', null, new: array_diff_key($data, ['account_password' => 1, 'info_password' => 1, 'relay_password' => 1]) + [
            'relay_key_changed' => filled($data['relay_password'] ?? null),
            'account_password_changed' => filled($data['account_password'] ?? null),
            'info_password_changed' => filled($data['info_password'] ?? null),
        ], actor: $request->user());

        return ApiResponse::ok($this->mailState());
    }

    /** Clear one entry of the email log, or all of it. */
    public function clearMailLog(Request $request, ActivityLogger $logger, ?int $id = null): JsonResponse
    {
        $this->authorizeAdmin($request);
        $removed = MailLog::clear($id);
        $logger->log('system.mail_log_cleared', null, new: ['entry' => $id ?? 'all', 'removed' => $removed], actor: $request->user());

        return ApiResponse::ok($this->mailState());
    }

    /** Sign in to the mail server with one mailbox; nothing is sent. */
    public function checkMail(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        $sender = $request->validate(['sender' => ['required', 'in:account,info,relay']])['sender'];
        $result = MailSettings::check($sender);
        $logger->log('system.mail_checked', null, new: ['sender' => $sender, 'ok' => $result['ok']], actor: $request->user());

        return ApiResponse::ok(['check' => $result] + $this->mailState());
    }

    /** Forget the settings saved in the app; the server's .env settings apply again. */
    public function resetMail(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        MailSettings::reset($request->user()->id);
        Cache::forget(MailCenter::LAST_ERROR_KEY);
        $logger->log('system.mail_reset', null, actor: $request->user());

        return ApiResponse::ok($this->mailState());
    }

    public function testMail(Request $request, MailCenter $mail): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'to' => ['required', 'email:filter', 'max:190'],
            'sender' => ['required', 'in:account,info'],
        ]);
        $error = $mail->send($data['sender'], $data['to'], $mail->mail(
            'ShopStock test email',
            'Email works!',
            ['This test came from the "'.$data['sender'].'" mailbox. Sign-up, sign-in, password codes and reports can now be sent by email.'],
            rows: [['Sent', now()->format('j M Y, g:i a')]],
        ));

        return $error === null
            ? ApiResponse::ok(['sent' => true] + $this->mailState())
            : ApiResponse::error($error, 'MAIL_FAILED', 502);
    }

    /** Older phones: "Tell everyone what's new" is an email to everyone. */
    public function news(Request $request, MailCenter $mail, ActivityLogger $logger): JsonResponse
    {
        $request->merge(['audience' => 'all', 'in_app' => true]);
        $answer = $this->email($request, $mail, $logger);
        $data = $answer->getData(true)['data'] ?? null;

        return is_array($data) ? ApiResponse::ok(['emails' => $data['emailed']]) : $answer;
    }

    /**
     * The developer emails everyone, or the people they chose. Each person
     * gets their own copy greeting them by name. Only confirmed emails get
     * it (a mistyped address bounces, and bounces send later mail to spam);
     * "everyone" also leaves out people who turned off "News from
     * ShopStock". With in_app, every chosen person also sees it under the
     * bell, confirmed email or not.
     *
     * The first email is sent at once, so a broken mail setup is shown here
     * and nothing else is sent; the rest go out after the answer.
     */
    public function email(Request $request, MailCenter $mail, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        $max = (int) config('shopstock.bulk_mail.max_per_send', 300);
        $data = $request->validate([
            'audience' => ['required', 'in:all,chosen'],
            'user_ids' => ['required_if:audience,chosen', 'array', 'max:'.$max],
            'user_ids.*' => ['integer', 'distinct'],
            'subject' => ['required', 'string', 'min:3', 'max:120'],
            'body' => ['required', 'string', 'min:5', 'max:4000'],
            'in_app' => ['sometimes', 'boolean'],
        ], ['user_ids.required_if' => 'Choose at least one person.']);
        $all = $data['audience'] === 'all';
        $inApp = (bool) ($data['in_app'] ?? true);
        $subject = trim($data['subject']);
        $body = trim($data['body']);

        $people = User::query()->where('is_active', true)->whereNull('removed_at')
            ->where('role', '!=', Role::Developer->value)
            ->when(! $all, fn ($q) => $q->whereIn('id', $data['user_ids']))
            ->with('shop')->orderBy('name')->get();
        $missing = $all ? 0 : count($data['user_ids']) - $people->count(); // blocked, removed or unknown

        $emailTo = [];
        $unconfirmed = [];
        $optedOut = 0;
        foreach ($people as $user) {
            if (! filled($user->email) || ! $user->hasVerifiedEmail()) {
                $unconfirmed[] = $user->name;
            } elseif ($all && ! $user->wantsEmail('news')) {
                $optedOut++;
            } else {
                $emailTo[] = $user;
            }
        }
        if ($emailTo === [] && ! ($inApp && $people->isNotEmpty())) {
            return ApiResponse::error($people->isEmpty()
                ? 'Nobody to send to: the people chosen are blocked or removed.'
                : 'Nobody can get this by email: '.($unconfirmed !== [] ? 'they have not confirmed their email yet' : 'they turned these emails off').'. Turn on "Also in the app" to reach them there.',
                'NOBODY_TO_EMAIL', 422);
        }
        if (count($emailTo) > $max) {
            return ApiResponse::error("That is more than {$max} emails at once, which the mail server may refuse. Choose fewer people.", 'TOO_MANY_EMAILS', 422);
        }

        // The first one now: if the mail server refuses, nobody gets anything and it can be tried again.
        if ($emailTo !== []) {
            $error = $mail->direct($emailTo[0], $subject, $body, bulk: $all);
            if ($error !== null) {
                return ApiResponse::error("Nothing was sent: {$error}", 'MAIL_FAILED', 503);
            }
            foreach (array_slice($emailTo, 1) as $user) {
                $mail->direct($user, $subject, $body, bulk: $all, now: false);
            }
        }
        if ($inApp && $people->isNotEmpty()) {
            $now = now();
            AppNotification::query()->insert($people->map(fn (User $u) => [
                'user_id' => $u->id, 'type' => $all ? 'app.news' : 'dev.message', 'title' => mb_substr($subject, 0, 120),
                'body' => mb_strimwidth($body, 0, 300, '…'), 'link' => null, 'created_at' => $now, 'read_at' => null,
            ])->all());
        }
        $logger->log('system.email_sent', null, new: [
            'audience' => $data['audience'], 'subject' => $subject, 'emails' => count($emailTo),
            'in_app' => $inApp ? $people->count() : 0, 'unconfirmed' => count($unconfirmed), 'opted_out' => $optedOut,
        ], actor: $request->user());

        return ApiResponse::ok([
            'emailed' => count($emailTo),
            'in_app' => $inApp ? $people->count() : 0,
            'unconfirmed' => count($unconfirmed),
            'unconfirmed_names' => array_slice($unconfirmed, 0, 10),
            'opted_out' => $optedOut,
            'missing' => $missing,
        ]);
    }

    /* ---------------------- Categories for every shop ---------------------- */

    /** The ready-made categories every new shop starts with. */
    public function starterCategories(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return ApiResponse::ok(['items' => StarterCategories::all(), 'shops' => Shop::query()->count(), 'icons' => self::CATEGORY_ICONS]);
    }

    public function updateStarterCategories(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'items' => ['present', 'array', 'max:60'],
            'items.*.name' => ['required', 'string', 'min:2', 'max:80'],
            'items.*.icon' => ['nullable', 'string', 'max:16'],
            'items.*.colour' => ['nullable', Rule::in(CategoryRequest::COLOURS)],
        ]);
        StarterCategories::save($data['items'], $request->user()->id);
        $logger->log('system.starter_categories_changed', null, new: ['names' => array_column(StarterCategories::all(), 'name')], actor: $request->user());

        return $this->starterCategories($request);
    }

    /**
     * Add one category to every shop that does not have it yet (by name),
     * and to the list for new shops. Nothing a shop already has changes.
     */
    public function pushCategory(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'icon' => ['nullable', 'string', 'max:16'],
            'colour' => ['nullable', Rule::in(CategoryRequest::COLOURS)],
        ]);
        $item = ['name' => preg_replace('/\s+/', ' ', trim($data['name'])) ?? $data['name'], 'icon' => $data['icon'] ?? '📦', 'colour' => $data['colour'] ?? 'sand'];
        $list = StarterCategories::all();
        if (! in_array(mb_strtolower($item['name']), array_map(fn ($c) => mb_strtolower($c['name']), $list), true)) {
            $list[] = $item;
            StarterCategories::save($list, $request->user()->id);
        }
        $shops = 0;
        Shop::query()->orderBy('id')->each(function (Shop $shop) use ($item, &$shops) {
            $shops += StarterCategories::addTo($shop, [$item]);
        });
        $logger->log('system.category_pushed', null, new: ['name' => $item['name'], 'shops' => $shops], actor: $request->user());

        return ApiResponse::ok(['added_to' => $shops] + $this->starterCategories($request)->getData(true)['data']);
    }

    /** Icons offered for categories (same as the shop's own category screen). */
    public const CATEGORY_ICONS = ['🧃', '🥤', '🍶', '🧊', '🥫', '🍞', '🍫', '🛒', '🧴', '🧼', '🫧', '💄', '🧽', '👶', '💊', '🪥', '👗', '👟', '📱', '🔌', '🏠', '✏️', '🎁', '📦'];

    /* --------------------------- App updates --------------------------- */

    /** The version on the server, and which version each person's phone runs. */
    public function release(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $server = Release::current();
        $users = User::query()->where('is_active', true)->whereNull('removed_at')->orderBy('name')
            ->get(['id', 'name', 'role'])
            ->map(function (User $u) use ($server) {
                $seen = Release::seenFor($u->id);

                return [
                    'id' => $u->id, 'name' => $u->name, 'role' => $u->role instanceof Role ? $u->role->value : $u->role,
                    'version' => $seen['version'] ?? null, 'built' => $seen['built'] ?? null,
                    'seen_at' => isset($seen['at']) ? date(DATE_ATOM, (int) $seen['at']) : null,
                    'latest' => $seen !== null && $server !== null && $seen['built'] === $server['built'],
                ];
            });

        return ApiResponse::ok(['server' => $server] + Release::settings() + ['users' => $users]);
    }

    public function updateRelease(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'auto_update' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);
        Release::save($data, $request->user()->id);
        $logger->log('system.release_settings', null, new: $data, actor: $request->user());

        return $this->release($request);
    }

    /** Send "a new version is ready" to every phone again (they update themselves). */
    public function pushUpdate(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['message' => ['nullable', 'string', 'max:300']]);
        $server = Release::current();
        if ($server === null) {
            return ApiResponse::error('No app version was found on the server. Upload the update zip first.', 'NO_RELEASE', 422);
        }
        Release::notifyUpdate($server['version'], ($data['message'] ?? null) ?: Release::settings()['notes']);
        $logger->log('system.release_pushed', null, new: $server, actor: $request->user());

        return ApiResponse::ok(['version' => $server['version']]);
    }

    /** Every open app reloads its figures now. */
    public function refreshEveryone(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->authorizeAdmin($request);
        Release::refreshEveryone();
        $logger->log('system.refresh_everyone', null, actor: $request->user());

        return ApiResponse::ok(['sent' => true]);
    }

    /* --------------------------- Backups --------------------------- */

    public function downloadBackup(Request $request, string $name, BackupService $backups, ActivityLogger $logger): BinaryFileResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(preg_match('/^shopstock-\d{8}-\d{6}\.'.BackupService::EXTENSION.'$/', $name) === 1, 404);
        try {
            $path = $backups->find($name);
        } catch (Throwable) {
            abort(404);
        }
        $logger->log('system.backup_downloaded', null, new: ['name' => $name], actor: $request->user());

        return response()->download($path, $name, ['Content-Type' => 'application/octet-stream']);
    }

    /* ------------------------- Danger zone ------------------------- */

    public function danger(Request $request, BackupService $backups, StockAdjustmentService $adjustments, AccountService $accounts, ActivityLogger $logger, Notifier $notifier): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'action' => ['required', 'in:'.implode(',', self::DANGER_ACTIONS)],
            'password' => ['required', 'string', 'max:255'],
            'confirm' => ['required', 'string'],
            'include_users' => ['sometimes', 'boolean'],
            'without_backup' => ['sometimes', 'boolean'],
        ]);
        /** @var User $dev */
        $dev = $request->user();
        if (! Hash::check($data['password'], $dev->password)) {
            return ApiResponse::error('Your password is not correct.', 'VALIDATION_FAILED', 422, ['password' => ['Your password is not correct.']]);
        }
        if (trim($data['confirm']) !== 'CLEAR') {
            return ApiResponse::error('Type CLEAR to confirm.', 'VALIDATION_FAILED', 422, ['confirm' => ['Type CLEAR in capital letters.']]);
        }
        $lock = Cache::lock('shopstock:danger', 300);
        abort_unless($lock->get(), 409, 'Another clean-up is running. Try again in a minute.');

        try {
            // Always a backup first, so a mistake can be undone.
            try {
                $backup = app()->environment('testing') ? ['name' => 'skipped-in-tests'] : $backups->create();
            } catch (Throwable $e) {
                if (! ($data['without_backup'] ?? false)) {
                    return ApiResponse::error('Nothing was cleared: the backup failed first ('.mb_substr($e->getMessage(), 0, 160).'). You can try again, or continue without a backup.', 'BACKUP_FAILED', 422);
                }
                $backup = ['name' => 'none (backup failed: '.mb_substr($e->getMessage(), 0, 80).')'];
            }

            $result = match ($data['action']) {
                'zero_stock' => $this->zeroStock($dev, $adjustments),
                'clear_sales' => $this->clearSales(),
                'delete_products' => $this->deleteProducts(false),
                'empty_all' => $this->deleteProducts(true),
            };
            if ($data['action'] === 'empty_all' && ($data['include_users'] ?? false)) {
                $result['users_removed'] = 0;
                User::query()->where('role', '!=', Role::Developer->value)->whereNull('removed_at')->get()
                    ->each(function (User $u) use ($dev, $accounts, &$result) {
                        $accounts->remove($dev, $u);
                        $result['users_removed']++;
                    });
            }
            $result['backup'] = $backup['name'];

            $logger->log('system.danger.'.$data['action'], null, new: $result, actor: $dev);
            $label = ['zero_stock' => 'All stock was set to 0', 'clear_sales' => 'All sales were cleared', 'delete_products' => 'All products were deleted', 'empty_all' => 'The shop was emptied'][$data['action']];
            $notifier->send('system.cleared', $label, 'Support cleared shop data. A backup was made first.', '/', [Role::Seller]);

            return ApiResponse::ok($result);
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, int> */
    private function zeroStock(User $dev, StockAdjustmentService $adjustments): array
    {
        $lines = Product::query()->where('stock_on_hand', '>', 0)->pluck('id')
            ->map(fn ($id) => ['product_id' => (int) $id, 'counted' => 0])->all();
        if ($lines !== []) {
            $adjustments->stockCount($dev, $lines, 'Support set all stock to 0');
        }

        return ['products_zeroed' => count($lines)];
    }

    /**
     * Sales and returns are removed; the stock they took is not given back
     * (the shelf is what it is). Use with "set stock to 0" for a fresh start.
     *
     * @return array<string, int>
     */
    private function clearSales(): array
    {
        return DB::transaction(function () {
            $count = DB::table('sales')->count();
            DB::table('sale_returns')->delete();
            DB::table('sale_items')->delete();
            DB::table('sales')->delete();

            return ['sales_removed' => $count];
        });
    }

    /** @return array<string, int> */
    private function deleteProducts(bool $everything): array
    {
        $photos = Product::query()->count() > 0;
        DB::statement('SET @shopstock_reset = 1');
        try {
            $result = $this->wipe($everything);
        } finally {
            DB::statement('SET @shopstock_reset = NULL');
        }
        if ($photos) {
            Storage::disk('local')->deleteDirectory('products');
        }

        return $result;
    }

    /** @return array<string, int> */
    private function wipe(bool $everything): array
    {
        return DB::transaction(function () use ($everything) {
            $result = ['products_removed' => DB::table('products')->count(), 'sales_removed' => DB::table('sales')->count()];
            foreach (['stock_movements', 'lease_payments', 'lease_items', 'leases', 'sale_returns', 'sale_items', 'sales', 'goods_receipt_items', 'goods_receipts', 'stock_adjustments', 'product_price_history', 'product_images', 'products'] as $table) {
                DB::table($table)->delete();
            }
            if ($everything) {
                $result['categories_removed'] = DB::table('categories')->count();
                DB::table('categories')->delete();
                DB::table('document_sequences')->delete();
                DB::table('app_notifications')->delete();
            }

            return $result;
        });
    }

    /** @return array<string, mixed> */
    private function mailState(): array
    {
        return MailSettings::forScreen() + [
            'last_sent' => Cache::get(MailCenter::LAST_SENT_KEY),
            'last_error' => Cache::get(MailCenter::LAST_ERROR_KEY),
            'log' => MailLog::query()->latest('id')->limit(15)->get()->map->toSummary()->values(),
        ];
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->can(Permission::SystemAdmin->value), 403);
    }
}
