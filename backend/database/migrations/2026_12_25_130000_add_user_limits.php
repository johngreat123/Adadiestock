<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-person limits set by support: bottom tabs hidden for one person, an
 * end time for their switched-off buttons and hidden tabs, and a block that
 * lifts by itself at a set time (with the reason shown at sign-in).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('hidden_tabs')->nullable()->after('blocked_permissions');
            $table->timestamp('limits_until')->nullable()->after('hidden_tabs');
            $table->timestamp('blocked_until')->nullable()->after('is_active');
            $table->string('block_reason', 200)->nullable()->after('blocked_until');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['hidden_tabs', 'limits_until', 'blocked_until', 'block_reason']);
        });
    }
};
