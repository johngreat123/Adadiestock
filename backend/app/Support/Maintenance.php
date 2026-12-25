<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Maintenance mode set by support: the app shows a "back soon" screen
 * instead of working, for everyone or for chosen people. It ends by itself
 * at the end time when one is set. Support (the developer) is never shut out.
 */
final class Maintenance
{
    public const KEY = 'maintenance';

    public const DEFAULT_MESSAGE = 'ShopStock is being updated. Please try again soon.';

    /** @return array{on: bool, message: string, until: string|null, everyone: bool, user_ids: list<int>, started_at: string|null} */
    public static function current(): array
    {
        $v = (array) (Setting::get(self::KEY) ?? []);

        return [
            'on' => (bool) ($v['on'] ?? false),
            'message' => (string) (($v['message'] ?? '') ?: self::DEFAULT_MESSAGE),
            'until' => $v['until'] ?? null,
            'everyone' => (bool) ($v['everyone'] ?? true),
            'user_ids' => array_values(array_map('intval', (array) ($v['user_ids'] ?? []))),
            'started_at' => $v['started_at'] ?? null,
        ];
    }

    /** On, and its end time (if any) not yet reached. */
    public static function active(): bool
    {
        $m = self::current();

        return $m['on'] && ($m['until'] === null || Carbon::parse($m['until'])->isFuture());
    }

    public static function appliesTo(?User $user): bool
    {
        if ($user === null || $user->role === Role::Developer || ! self::active()) {
            return false;
        }
        $m = self::current();

        return $m['everyone'] || in_array($user->id, $m['user_ids'], true);
    }

    /** What the app shows this person, or null when the app works normally. @return array{message: string, until: string|null}|null */
    public static function forUser(?User $user): ?array
    {
        if (! self::appliesTo($user)) {
            return null;
        }
        $m = self::current();

        return ['message' => $m['message'], 'until' => $m['until']];
    }
}
