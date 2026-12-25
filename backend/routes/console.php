<?php

use App\Models\AppNotification;
use Illuminate\Support\Facades\Schedule;

/*
| Nightly jobs (Africa/Accra). Needs one cron entry on the server:
|   * * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
*/

// 01:30 encrypted backup (database + photos), copied off the server.
Schedule::command('shopstock:backup')->dailyAt('01:30')->withoutOverlapping();

// 02:00 cached stock must match the ledger.
Schedule::command('shopstock:reconcile-stock')->dailyAt('02:00')->withoutOverlapping();

// 02:15 no activity-log entry was changed or removed.
Schedule::command('shopstock:verify-audit')->dailyAt('02:15')->withoutOverlapping();

// Old notifications are cleared after 60 days.
Schedule::call(fn () => AppNotification::query()->where('created_at', '<', now()->subDays((int) config('shopstock.notifications.keep_days', 60)))->delete())
    ->dailyAt('03:00')->name('prune-notifications')->withoutOverlapping();
