<?php

namespace App\Support;

use App\Http\Resources\MeResource;
use App\Models\ActivityLog;
use App\Models\User;

/**
 * What the live connection (server-sent events) tells a phone besides
 * notifications: every shop activity as it happens, and when the person's
 * own account or the maintenance switch changes.
 */
class LiveEvents
{
    /** Activity a phone may hear about: shop work, never sign-ins, addresses or support actions. */
    public const SHOP = ['sale.', 'goods.', 'stock.', 'product.', 'category.', 'lease.', 'return.', 'price.', 'system.layout_changed', 'system.access_changed', 'system.maintenance'];

    public static function latestId(): int
    {
        return (int) ActivityLog::query()->max('id');
    }

    /**
     * New activity after $after, as small payloads (no old/new values, no IP).
     *
     * @param  int  $after  moved on to the last row read
     * @param  bool  $everything  true for the support desk, false for a phone
     * @return list<array<string, mixed>>
     */
    public static function activity(int &$after, ?User $viewer, bool $everything = false, int $limit = 100): array
    {
        $rows = ActivityLog::query()->where('id', '>', $after)->orderBy('id')->limit($limit)
            ->get(['id', 'user_id', 'shop_id', 'action', 'subject_type', 'subject_id', 'created_at']);
        $after = (int) ($rows->last()?->id ?? $after);

        return $rows->filter(fn (ActivityLog $l) => $everything || self::forPhone($l, $viewer))->map(fn (ActivityLog $l) => [
            'id' => $l->id,
            'action' => $l->action,
            'subject' => $l->subject_type ? ['type' => class_basename($l->subject_type), 'id' => $l->subject_id] : null,
            'mine' => $viewer !== null && $l->user_id === $viewer->id,
            'at' => $l->created_at?->toIso8601String(),
        ] + ($everything ? ['user_id' => $l->user_id] : []))->values()->all();
    }

    private static function forPhone(ActivityLog $l, ?User $viewer): bool
    {
        if ($viewer && $l->subject_id === $viewer->id && in_array($l->subject_type, [User::class, (new User)->getMorphClass()], true)) {
            return true; // Something done to this person's own account.
        }
        foreach (self::SHOP as $prefix) {
            if (str_starts_with($l->action, $prefix)) {
                // Support switches (layout, access, maintenance) are for everyone;
                // anything else only for the people of the shop it happened in.
                return str_starts_with($l->action, 'system.') || ($l->shop_id !== null && $l->shop_id === $viewer?->shop_id);
            }
        }

        return false;
    }

    /**
     * A fingerprint of what the phone knows about its person (permissions,
     * switched-off buttons, hidden tabs, layout, maintenance, active or not).
     * When it changes the phone reloads "who am I".
     *
     * @return array{account: string, maintenance: array<string, mixed>|null, active: bool}
     */
    public static function state(int $userId): array
    {
        $user = User::query()->find($userId);
        if (! $user) {
            return ['account' => 'gone', 'maintenance' => null, 'active' => false];
        }
        $me = (new MeResource($user))->resolve(request());
        unset($me['last_login_at'], $me['server_time']);

        return [
            'account' => hash('xxh128', json_encode($me).'|'.(int) $user->is_active.'|'.($user->blocked_until ?? '')),
            'maintenance' => Maintenance::forUser($user),
            'active' => (bool) $user->is_active,
        ];
    }
}
