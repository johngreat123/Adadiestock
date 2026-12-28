<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The optional email service (Brevo, Mailgun, SendGrid, Zoho…) that sends
 * every email, so it reaches the inbox instead of spam. Its key is stored
 * encrypted, like the mailbox passwords.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_settings', function (Blueprint $table) {
            $table->string('relay_host', 190)->nullable()->after('info_password')->comment('Email service SMTP server, e.g. smtp-relay.brevo.com');
            $table->unsignedSmallInteger('relay_port')->nullable()->after('relay_host');
            $table->string('relay_encryption', 5)->nullable()->after('relay_port');
            $table->string('relay_username', 190)->nullable()->after('relay_encryption')->comment('SMTP login from the service');
            $table->text('relay_password')->nullable()->after('relay_username')->comment('SMTP key; the app encrypts it on first use');
        });
    }

    public function down(): void
    {
        Schema::table('mail_settings', function (Blueprint $table) {
            $table->dropColumn(['relay_host', 'relay_port', 'relay_encryption', 'relay_username', 'relay_password']);
        });
    }
};
