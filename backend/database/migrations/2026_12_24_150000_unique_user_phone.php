<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phone numbers can be used to sign in, so each one belongs to one account.
 * Existing numbers are tidied into one form; a number used twice is kept
 * only on the account that signed in most recently.
 */
return new class extends Migration
{
    public function up(): void
    {
        $seen = [];
        $users = DB::table('users')->whereNotNull('phone')->orderByDesc('last_login_at')->orderBy('id')->get(['id', 'phone', 'removed_at']);
        foreach ($users as $u) {
            $phone = $u->removed_at ? null : Phone::normalize($u->phone);
            if ($phone !== null && isset($seen[$phone])) {
                $phone = null;
            }
            if ($phone !== null) {
                $seen[$phone] = true;
            }
            if ($phone !== $u->phone) {
                DB::table('users')->where('id', $u->id)->update(['phone' => $phone]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
        });
    }
};
