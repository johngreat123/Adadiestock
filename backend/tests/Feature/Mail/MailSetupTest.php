<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\MailLog;
use App\Services\MailCenter;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => config(['shopstock.mail' => ['host' => 'mail.server.example', 'port' => 465, 'encryption' => 'ssl', 'from_name' => 'Shop', 'account_address' => 'it@server.example', 'account_password' => 'from-env', 'info_address' => 'info@server.example', 'info_password' => 'from-env-2']]));

it('trims pasted addresses and passwords, and says where each value comes from', function () {
    actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/mail', ['account_address' => ' it@shop.example ', 'account_password' => "  pa ss+/=\n"])->assertOk()
        ->assertJsonPath('data.sources.account_address', 'saved')->assertJsonPath('data.sources.info_address', 'env')
        ->assertJsonMissingPath('data.account_password');
    expect(MailSettings::current()['account_address'])->toBe('it@shop.example')
        ->and(MailSettings::current()['account_password'])->toBe('pa ss+/=')
        ->and(Crypt::decryptString(DB::table('mail_settings')->value('account_password')))->toBe('pa ss+/=');
});

it('goes back to the server settings and keeps the email switches', function () {
    actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/mail', ['account_address' => 'it@shop.example', 'account_password' => 'saved-one', 'events' => ['welcome' => false]])->assertOk();
    $this->deleteJson('/api/v1/system/mail')->assertOk()->assertJsonPath('data.sources.account_address', 'env')->assertJsonPath('data.events.welcome', false);
    expect(MailSettings::current()['account_password'])->toBe('from-env');
});

it('checks a mailbox sign-in without sending, and explains a wrong password', function () {
    actingAsRole(Role::Developer);
    config(['shopstock.mail.host' => '']);
    $this->postJson('/api/v1/system/mail/check', ['sender' => 'info'])->assertOk()->assertJsonPath('data.check.ok', false)
        ->assertJsonPath('data.check.message', 'Not set up: fill in the mail server, the address and the password.');
    expect(MailSettings::explain('Expected response code "235" but got code "535", with message "535 Incorrect authentication data".', 'it@server.example'))
        ->toContain('password is wrong for it@server.example')->toContain('cPanel');
});

it('does not save a mailbox password the mail server rejects, and keeps the working one', function () {
    actingAsRole(Role::Developer);
    $tries = [];
    MailSettings::$probe = function (array $c, string $address, string $password) use (&$tries) {
        $tries[] = [$c['host'], $address, $password];

        return $password === 'right-one' ? null : 'Expected response code "235" but got code "535", with message "535 Incorrect authentication data".';
    };
    try {
        $this->putJson('/api/v1/system/mail', ['account_address' => 'it@shop.example', 'account_password' => 'right-one'])->assertOk();
        // e.g. the browser filled in the user's own sign-in password by itself
        $this->putJson('/api/v1/system/mail', ['account_address' => 'it@shop.example', 'account_password' => 'own-login-pass', 'from_name' => 'Changed'])
            ->assertStatus(422)->assertJsonValidationErrors('account_password');
        expect(MailSettings::current()['account_password'])->toBe('right-one')
            ->and(MailSettings::current()['from_name'])->toBe('Shop') // nothing of that save was kept
            ->and($tries)->toBe([['mail.server.example', 'it@shop.example', 'right-one'], ['mail.server.example', 'it@shop.example', 'own-login-pass']]);
        // a blank password keeps the saved one and needs no sign-in
        $this->putJson('/api/v1/system/mail', ['from_name' => 'Changed', 'account_password' => ''])->assertOk();
        expect(count($tries))->toBe(2)->and(MailSettings::current()['account_password'])->toBe('right-one');
    } finally {
        MailSettings::$probe = null;
    }
});

it('sends through an email service when one is set up, and never shows its key', function () {
    actingAsRole(Role::Developer);
    $tries = [];
    MailSettings::$probe = function (array $c, string $login, string $key) use (&$tries) {
        $tries[] = [$c['host'], $c['port'], $login];

        return $key === 'xsmtpsib-right' ? null : 'Expected response code "235" but got code "535", with message "535 5.7.8 Authentication failed".';
    };
    try {
        $this->putJson('/api/v1/system/mail', ['relay_host' => 'smtp-relay.brevo.com', 'relay_port' => 587, 'relay_encryption' => 'tls', 'relay_username' => '9a1b2c@smtp-brevo.com', 'relay_password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('relay_password');
        expect(MailSettings::relayReady())->toBeFalse();

        $this->putJson('/api/v1/system/mail', ['relay_host' => 'smtp-relay.brevo.com', 'relay_port' => 587, 'relay_encryption' => 'tls', 'relay_username' => '9a1b2c@smtp-brevo.com', 'relay_password' => 'xsmtpsib-right'])
            ->assertOk()->assertJsonPath('data.relay_ready', true)->assertJsonPath('data.relay_password_set', true)->assertJsonMissingPath('data.relay_password');
        expect(json_encode(DB::table('mail_settings')->first()))->not->toContain('xsmtpsib-right')
            ->and($tries[1])->toBe(['smtp-relay.brevo.com', 587, '9a1b2c@smtp-brevo.com']);
        $this->postJson('/api/v1/system/mail/check', ['sender' => 'relay'])->assertOk()->assertJsonPath('data.check.ok', true);

        // The service signs in with its own login; the email still comes from the mailbox.
        $config = MailSettings::relayConfig(MailSettings::current());
        expect($config['host'])->toBe('smtp-relay.brevo.com')->and($config['username'])->toBe('9a1b2c@smtp-brevo.com')
            ->and($config['password'])->toBe('xsmtpsib-right')->and($config['scheme'])->toBe('smtp');

        // Turned off: forgotten, and the mailboxes send again.
        $this->putJson('/api/v1/system/mail', ['relay_off' => true])->assertOk()->assertJsonPath('data.relay_ready', false)->assertJsonPath('data.relay_host', '');
        expect(MailSettings::current()['relay_password'])->toBe('');
    } finally {
        MailSettings::$probe = null;
    }
});

it('keeps a log of every email, with the mailbox it came from', function () {
    Mail::fake();
    $mail = app(MailCenter::class);
    expect($mail->send('info', 'ama@shop.test', $mail->mail('Hello', 'Hi')->addFile('x', 'a.pdf', 'application/pdf')))->toBeNull();
    $log = MailLog::query()->latest('id')->first();
    expect($log->status)->toBe('sent')->and($log->sender)->toBe('info')->and($log->to)->toBe(['ama@shop.test'])->and($log->attachments)->toBe(1);

    actingAsRole(Role::Developer);
    $this->getJson('/api/v1/system/mail')->assertOk()->assertJsonPath('data.log.0.subject', 'Hello');
});

it('lets only the developer check or reset email', function () {
    actingAsRole(Role::Seller);
    $this->postJson('/api/v1/system/mail/check', ['sender' => 'info'])->assertForbidden();
    $this->deleteJson('/api/v1/system/mail')->assertForbidden();
});

it('takes up the email settings that came in an uploaded update, once, then deletes the file', function () {
    $path = base_path(MailSettings::SHIPPED);
    $seal = fn (array $v) => file_put_contents($path, Crypt::encryptString(json_encode($v)));
    try {
        $seal(['host' => 'mail.shop.example', 'port' => 465, 'encryption' => 'ssl', 'account_address' => 'it@shop.example', 'account_password' => 'new-pass', 'info_address' => 'info@shop.example', 'info_password' => 'new-pass-2']);
        expect(MailSettings::applyShipped())->toBeTrue()->and(is_file($path))->toBeFalse();
        $c = MailSettings::current();
        expect($c['host'])->toBe('mail.shop.example')->and($c['account_password'])->toBe('new-pass')->and($c['info_password'])->toBe('new-pass-2')
            ->and(ActivityLog::query()->where('action', 'system.mail_updated')->exists())->toBeTrue();

        // Changed in the app afterwards; the same upload again does not undo it.
        MailSettings::save(['account_password' => 'typed-in-app'], null);
        $seal(['host' => 'mail.shop.example', 'port' => 465, 'encryption' => 'ssl', 'account_address' => 'it@shop.example', 'account_password' => 'new-pass', 'info_address' => 'info@shop.example', 'info_password' => 'new-pass-2']);
        MailSettings::applyShipped();
        expect(MailSettings::current()['account_password'])->toBe('typed-in-app');

        // Sealed with another key: ignored and removed.
        file_put_contents($path, 'not-for-this-site');
        expect(MailSettings::applyShipped())->toBeFalse()->and(is_file($path))->toBeFalse();
        expect(MailSettings::applyShipped())->toBeNull();
    } finally {
        @unlink($path);
    }
});

it('takes a password typed straight into the table and encrypts it on first use', function () {
    DB::table('mail_settings')->updateOrInsert(['id' => 1], ['info_address' => 'info@shop.example', 'info_password' => "  typed-in-phpmyadmin \n"]);
    expect(MailSettings::current()['info_password'])->toBe('typed-in-phpmyadmin');
    $stored = DB::table('mail_settings')->value('info_password');
    expect($stored)->not->toContain('typed-in-phpmyadmin')->and(Crypt::decryptString($stored))->toBe('typed-in-phpmyadmin');
    expect(MailSettings::current()['info_password'])->toBe('typed-in-phpmyadmin');
});

it('clears one entry of the email log, or all of it, for the developer only', function () {
    $row = fn (string $subject) => MailLog::query()->create(['sender' => 'account', 'from_address' => 'it@shop.example', 'to' => ['a@shop.example'], 'subject' => $subject, 'status' => 'failed', 'error' => 'x', 'attachments' => 0]);
    $one = $row('First');
    $row('Second');
    $row('Third');

    actingAsRole(Role::Seller);
    $this->deleteJson('/api/v1/system/mail/log')->assertForbidden();
    expect(MailLog::query()->count())->toBe(3);

    actingAsRole(Role::Developer);
    $this->deleteJson("/api/v1/system/mail/log/{$one->id}")->assertOk()->assertJsonCount(2, 'data.log');
    expect(MailLog::query()->whereKey($one->id)->exists())->toBeFalse();
    $this->deleteJson('/api/v1/system/mail/log')->assertOk()->assertJsonCount(0, 'data.log');
    expect(MailLog::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'system.mail_log_cleared')->count())->toBe(2);
});
