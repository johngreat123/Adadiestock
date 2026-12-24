<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings (key/value) and the hash-chained, append-only audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 60)->index();
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->char('prev_hash', 64);
            $table->char('hash', 64)->unique();
            $table->timestamp('created_at');

            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });

        // Single-row table holding the head of the hash chain. Locking this row
        // serialises writers so the chain can never fork.
        Schema::create('audit_chain_head', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->char('last_hash', 64);
        });
        DB::table('audit_chain_head')->insert(['id' => 1, 'last_hash' => str_repeat('0', 64)]);

        // Append-only at database level: nobody (including the developer) can
        // edit or delete an audit entry through SQL.
        DB::unprepared("
            CREATE TRIGGER activity_logs_no_update BEFORE UPDATE ON activity_logs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_logs is append-only'
        ");
        DB::unprepared("
            CREATE TRIGGER activity_logs_no_delete BEFORE DELETE ON activity_logs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_logs is append-only'
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS activity_logs_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS activity_logs_no_delete');
        Schema::dropIfExists('audit_chain_head');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('settings');
    }
};
