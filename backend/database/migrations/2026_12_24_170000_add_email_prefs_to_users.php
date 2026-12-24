<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which emails each person wants (sign-in alerts, news, stock alerts). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'email_prefs')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('email_prefs')->nullable()->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'email_prefs')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('email_prefs'));
        }
    }
};
