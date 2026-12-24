<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * The developer monitors and configures the system; he does not sell, add
 * stock, edit products or change prices. Re-apply the role permissions so the
 * developer role loses those rights on shops that are already running.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        // Permissions follow the code; nothing to undo.
    }
};
