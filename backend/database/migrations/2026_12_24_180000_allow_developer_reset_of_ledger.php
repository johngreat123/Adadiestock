<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The stock ledger and price history stay append-only, except during the
 * developer's danger-zone clean-up (password + CLEAR + backup first), which
 * sets the session flag @shopstock_reset = 1 for that one connection.
 */
return new class extends Migration
{
    private const TABLES = ['stock_movements', 'product_price_history'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb') {
            return;
        }
        foreach (self::TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
            DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table}
                FOR EACH ROW BEGIN
                    IF @shopstock_reset IS NULL OR @shopstock_reset <> 1 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql' && DB::getDriverName() !== 'mariadb') {
            return;
        }
        foreach (self::TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
            DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
        }
    }
};
