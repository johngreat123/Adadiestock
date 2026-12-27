<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AppNotification;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Support\CurrentShop;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Creates in-app notifications. Phones receive them live through the
 * notifications stream (server-sent events) and see them under the bell.
 * A failure here never breaks the sale or stock change that caused it.
 */
class Notifier
{
    /**
     * @param  list<Role>|null  $roles  null = everyone who can sign in
     * @param  bool  $silent  delivered live but already read (no bell count): used for signals like "refresh"
     */
    public function send(string $type, string $title, ?string $body = null, ?string $link = null, ?array $roles = null, ?User $except = null, bool $silent = false): void
    {
        try {
            if (! Schema::hasTable('app_notifications')) {
                return;
            }
            $users = User::query()
                ->where('is_active', true)->whereNull('removed_at')
                ->when($roles !== null, fn ($q) => $q->whereIn('role', array_map(fn (Role $r) => $r->value, $roles)))
                ->when($except !== null, fn ($q) => $q->whereKeyNot($except->id))
                // Inside a shop: only that shop's people (and the developer) hear about it.
                ->when(CurrentShop::active(), fn ($q) => $q->where(fn ($q) => $q->where('role', Role::Developer->value)->orWhere('shop_id', CurrentShop::id())))
                ->pluck('id');
            $now = now();
            $rows = $users->map(fn ($id) => [
                'user_id' => $id, 'type' => $type, 'title' => mb_substr($title, 0, 120),
                'body' => $body === null ? null : mb_substr($body, 0, 300), 'link' => $link, 'created_at' => $now,
                'read_at' => $silent ? $now : null,
            ])->all();
            if ($rows !== []) {
                AppNotification::query()->insert($rows);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The account was approved (or removed): the "waiting for your approval"
     * alert is done. It is rewritten and marked read everywhere, and open
     * phones are told to reload their bell list.
     */
    public function resolvePending(User $user, string $outcome = 'approved'): void
    {
        try {
            $done = AppNotification::query()->where('type', 'user.pending')
                ->where(fn ($q) => $q->where('link', "/support?user={$user->id}#users")
                    ->orWhere(fn ($q) => $q->where('link', '/support')->where('body', 'like', $user->email.' is waiting%')))
                ->update([
                    'type' => 'user.approved',
                    'title' => mb_substr($outcome === 'approved' ? "{$user->name} was approved ✓" : "{$user->name}'s sign-up was removed", 0, 120),
                    'body' => $outcome === 'approved' ? 'They can sign in now.' : null,
                    'read_at' => now(),
                ]);
            if ($done > 0) {
                $this->send('notes.changed', 'Notifications updated', null, null, [Role::Developer], silent: true);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Everyone in one shop. */
    public function sendTo(Shop $shop, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        try {
            $now = now();
            $rows = User::query()->where('shop_id', $shop->id)->whereNull('removed_at')->pluck('id')
                ->map(fn ($id) => ['user_id' => $id, 'type' => $type, 'title' => mb_substr($title, 0, 120), 'body' => $body === null ? null : mb_substr($body, 0, 300), 'link' => $link, 'created_at' => $now, 'read_at' => null])->all();
            if ($rows !== []) {
                AppNotification::query()->insert($rows);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function toUser(User $user, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        try {
            AppNotification::query()->create(['user_id' => $user->id, 'type' => $type, 'title' => $title, 'body' => $body, 'link' => $link]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A sale or correction took a product down to (or below) its reorder level. */
    public function stockLevel(Product $product, int $before, int $after): void
    {
        if ($after <= 0 && $before > 0) {
            $this->send('stock.out', "{$product->name} is out of stock", 'It cannot be sold until you add stock.', "/products/{$product->id}");
            app(MailCenter::class)->outOfStock($product->name);
        } elseif ($after > 0 && $after <= $product->reorder_level && $before > $product->reorder_level) {
            $this->send('stock.low', "{$product->name} is running low", "Only {$after} left (reorder at {$product->reorder_level}).", "/products/{$product->id}");
        }
    }
}
