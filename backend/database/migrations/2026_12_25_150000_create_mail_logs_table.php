<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every email the shop tries to send: who from, to whom, and whether it went. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_logs', function (Blueprint $table) {
            $table->id();
            $table->string('sender', 20);          // account | info
            $table->string('from_address', 190)->nullable();
            $table->json('to');
            $table->string('subject', 200);
            $table->string('status', 10);          // sent | failed | logged (email not set up)
            $table->string('error', 500)->nullable();
            $table->unsignedTinyInteger('attachments')->default(0);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_logs');
    }
};
