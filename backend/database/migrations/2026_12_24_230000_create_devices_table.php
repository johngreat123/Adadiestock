<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every phone or tablet the app runs on gets its own id (made on the phone
 * the first time it opens the app) and a short code like D-0007, with what
 * kind of device it is and who uses it — so the developer can see them and
 * send a message to one person or one device.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('devices')) {
            Schema::create('devices', function (Blueprint $table) {
                $table->id();
                $table->uuid('uid')->unique();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type', 12)->default('phone');      // phone | tablet | desktop
                $table->string('os', 30)->nullable();               // Android, iOS, iPadOS…
                $table->string('os_version', 20)->nullable();
                $table->string('brand', 40)->nullable();            // Samsung, Tecno, Apple…
                $table->string('model', 60)->nullable();            // SM-A145F, iPhone…
                $table->string('browser', 30)->nullable();
                $table->boolean('installed')->default(false);       // opened from the home screen
                $table->string('screen', 20)->nullable();           // 393x873
                $table->string('app_version', 20)->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 300)->nullable();
                $table->timestamp('first_seen_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'last_seen_at']);
            });
        }
        if (! Schema::hasColumn('app_notifications', 'device_id')) {
            Schema::table('app_notifications', function (Blueprint $table) {
                // Set = only that device shows it (a message to one phone).
                $table->foreignId('device_id')->nullable()->after('user_id')->constrained('devices')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('app_notifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('device_id');
        });
        Schema::dropIfExists('devices');
    }
};
