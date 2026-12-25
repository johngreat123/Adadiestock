<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - users.blocked_permissions: buttons the developer switched off for one person
 *   (on top of the shop-wide access settings). The server refuses them too.
 * - devices.lat/lng: where a phone is, only when its user chose to share it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'blocked_permissions')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('blocked_permissions')->nullable()->after('email_prefs');
            });
        }
        if (! Schema::hasColumn('devices', 'lat')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->decimal('lat', 9, 6)->nullable()->after('ip');
                $table->decimal('lng', 9, 6)->nullable()->after('lat');
                $table->unsignedInteger('accuracy_m')->nullable()->after('lng');
                $table->timestamp('located_at')->nullable()->after('accuracy_m');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('blocked_permissions'));
        Schema::table('devices', fn (Blueprint $t) => $t->dropColumn(['lat', 'lng', 'accuracy_m', 'located_at']));
    }
};
