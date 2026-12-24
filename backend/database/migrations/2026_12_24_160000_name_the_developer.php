<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The built-in developer account was first created as "ShopStock Support".
 * It is John Seglah's account: he developed the system.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'developer')
            ->whereIn('name', ['ShopStock Support', 'Developer'])
            ->update(['name' => 'John Seglah']);
    }

    public function down(): void
    {
        // Keep the name.
    }
};
