<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invites: who brought whom. Each person's share link carries an encrypted
 * code; a sign-up through it records the person who shared it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'referred_by')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('referred_by')->nullable()->after('role')->constrained('users')->nullOnDelete();
                $table->unsignedInteger('invites_shared')->default(0)->after('referred_by');
                $table->unsignedInteger('invite_opens')->default(0)->after('invites_shared');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropColumn(['invites_shared', 'invite_opens']);
        });
    }
};
