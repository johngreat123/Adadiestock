<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Email setup in its own table, one row (id 1), a column for each value.
 * A password typed straight into account_password / info_password (for
 * example in phpMyAdmin) is encrypted by the app the first time it is read.
 * Empty columns fall back to the server's .env. Moves what was saved before
 * in settings → mail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('host', 190)->nullable()->comment('SMTP server, e.g. mail.yourdomain.com');
            $table->unsignedSmallInteger('port')->nullable()->comment('465 for ssl, 587 for tls');
            $table->string('encryption', 5)->nullable()->comment('ssl, tls or none');
            $table->string('from_name', 80)->nullable();
            $table->string('account_address', 190)->nullable()->comment('Mailbox for sign-in codes, welcome and alerts');
            $table->text('account_password')->nullable()->comment('Type the password; the app encrypts it on first use');
            $table->string('info_address', 190)->nullable()->comment('Mailbox for reports, exports and news');
            $table->text('info_password')->nullable()->comment('Type the password; the app encrypts it on first use');
            $table->json('events')->nullable()->comment('Which automatic emails are on');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        $old = DB::table('settings')->where('key', 'mail')->value('value');
        $old = is_string($old) ? (array) json_decode($old, true) : [];
        $pick = fn (string $k) => isset($old[$k]) && $old[$k] !== '' ? $old[$k] : null;
        DB::table('mail_settings')->insert([
            'id' => 1,
            'host' => $pick('host'), 'port' => $pick('port'), 'encryption' => $pick('encryption'), 'from_name' => $pick('from_name'),
            'account_address' => $pick('account_address'), 'account_password' => $pick('account_password'),
            'info_address' => $pick('info_address'), 'info_password' => $pick('info_password'),
            'events' => isset($old['events']) ? json_encode($old['events']) : null,
            'updated_at' => now(),
        ]);
        DB::table('settings')->where('key', 'mail')->delete();
    }

    public function down(): void
    {
        $row = DB::table('mail_settings')->where('id', 1)->first();
        if ($row) {
            $value = array_filter([
                'host' => $row->host, 'port' => $row->port, 'encryption' => $row->encryption, 'from_name' => $row->from_name,
                'account_address' => $row->account_address, 'account_password' => $row->account_password,
                'info_address' => $row->info_address, 'info_password' => $row->info_password,
                'events' => $row->events ? json_decode($row->events, true) : null,
            ], fn ($v) => $v !== null);
            DB::table('settings')->updateOrInsert(['key' => 'mail'], ['value' => json_encode($value), 'updated_at' => now()]);
        }
        Schema::dropIfExists('mail_settings');
    }
};
