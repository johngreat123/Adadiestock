<?php

use App\Models\User;
use App\Services\Notifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * "X signed up — waiting for your approval" stayed in the bell after the
 * account was approved. Close the alerts of everyone who is no longer waiting.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_notifications')) {
            return;
        }
        User::query()->get()->each(function (User $u) {
            if (! $u->isPending()) {
                app(Notifier::class)->resolvePending($u, $u->removed_at === null ? 'approved' : 'removed');
            }
        });
    }

    public function down(): void
    {
        // Nothing to undo.
    }
};
