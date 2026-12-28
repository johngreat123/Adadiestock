<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Services\MailCenter;
use App\Services\Notifier;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

/**
 * Email settings: the SMTP server, two sender mailboxes and which automatic
 * emails go out. Saved in the app by the developer (Support → Email), with
 * the .env values (config shopstock.mail) as the fallback. Passwords are
 * stored encrypted with APP_KEY and never sent back to any phone.
 *
 * Optional "email service" (relay: Brevo, Mailgun, SendGrid, Zoho…): when its
 * server, login and key are set, every email goes out through it, still from
 * the same mailbox addresses. Big services are trusted by Gmail and Outlook;
 * a shared web host's mail server often is not, so mail lands in spam. If the
 * service refuses, the mailbox's own server sends it instead.
 */
class MailSettings
{
    public const SENDERS = ['account', 'info'];

    /**
     * Email settings that came inside an uploaded update, encrypted with the
     * site's APP_KEY by deploy/seal-mail.php. Applied once, then deleted.
     */
    public const SHIPPED = 'bootstrap/mail-settings.enc';

    private const SHIPPED_KEYS = ['host', 'port', 'encryption', 'from_name', 'account_address', 'account_password', 'info_address', 'info_password'];

    /** Automatic emails that can be switched off. */
    public const EVENTS = [
        'welcome' => 'Welcome email after sign-up (with the email code)',
        'signup_alert' => 'New sign-up alert to the account mailbox',
        'approved' => 'Account approved',
        'login_alert' => 'Sign-in alert',
        'password_changed' => 'Password changed',
        'low_stock' => 'Out-of-stock alert to the shop owner',
    ];

    /**
     * @return array<string, mixed> the full settings, passwords decrypted (server use only)
     */
    public static function current(): array
    {
        $env = (array) config('shopstock.mail');
        $saved = self::saved();

        $pick = fn (string $key, mixed $default = null) => filled($saved[$key] ?? null) ? $saved[$key] : ($env[$key] ?? $default);

        return [
            'host' => (string) $pick('host', ''),
            'port' => (int) $pick('port', 465),
            'encryption' => in_array($pick('encryption'), ['ssl', 'tls', 'none'], true) ? $pick('encryption') : 'ssl',
            'from_name' => (string) $pick('from_name', 'ShopStock'),
            'account_address' => (string) $pick('account_address', ''),
            'account_password' => self::secret($saved['account_password'] ?? null, 'account_password') ?? (string) ($env['account_password'] ?? ''),
            'info_address' => (string) $pick('info_address', ''),
            'info_password' => self::secret($saved['info_password'] ?? null, 'info_password') ?? (string) ($env['info_password'] ?? ''),
            'events' => array_merge(array_fill_keys(array_keys(self::EVENTS), true), (array) ($saved['events'] ?? [])),
            'relay_host' => (string) ($saved['relay_host'] ?? ''),
            'relay_port' => (int) ($saved['relay_port'] ?? 587),
            'relay_encryption' => in_array($saved['relay_encryption'] ?? null, ['ssl', 'tls'], true) ? $saved['relay_encryption'] : 'tls',
            'relay_username' => (string) ($saved['relay_username'] ?? ''),
            'relay_password' => self::secret($saved['relay_password'] ?? null, 'relay_password') ?? '',
        ];
    }

    /** The email service is set up: server, login and key. */
    public static function relayReady(): bool
    {
        $c = self::current();

        return $c['relay_host'] !== '' && $c['relay_username'] !== '' && $c['relay_password'] !== '';
    }

    /**
     * What the developer's screen sees: everything except the passwords.
     *
     * @return array<string, mixed>
     */
    public static function forScreen(): array
    {
        $c = self::current();
        $c['account_password_set'] = $c['account_password'] !== '';
        $c['info_password_set'] = $c['info_password'] !== '';
        $c['relay_password_set'] = $c['relay_password'] !== '';
        $c['relay_ready'] = self::relayReady();
        unset($c['account_password'], $c['info_password'], $c['relay_password']);
        $c['ready'] = self::ready('account') || self::ready('info');
        $c['sources'] = self::sources();
        $c['event_labels'] = self::EVENTS;

        return $c;
    }

    /**
     * Save from the developer's screen. A blank password keeps the saved one.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(array $data, ?int $userId): void
    {
        $saved = self::saved();
        foreach (['host', 'port', 'encryption', 'from_name', 'account_address', 'info_address', 'relay_host', 'relay_port', 'relay_encryption', 'relay_username'] as $key) {
            if (array_key_exists($key, $data)) {
                // Pasted values often carry spaces or a line break at the end.
                $saved[$key] = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
            }
        }
        foreach (['account_password', 'info_password', 'relay_password'] as $key) {
            $value = is_string($data[$key] ?? null) ? trim($data[$key], " \t\n\r\0\x0B") : null;
            if (filled($value)) {
                $saved[$key] = Crypt::encryptString($value);
            }
        }
        // Turning the email service off forgets its key too.
        if (! empty($data['relay_off'])) {
            unset($saved['relay_host'], $saved['relay_port'], $saved['relay_encryption'], $saved['relay_username'], $saved['relay_password']);
        }
        if (isset($data['events']) && is_array($data['events'])) {
            $saved['events'] = array_intersect_key(array_map('boolval', $data['events']), self::EVENTS);
        }
        self::store($saved, $userId);
    }

    /**
     * Take up the email settings from an uploaded update (first request after
     * the upload). The same settings are applied only once, so changes made
     * in the app afterwards stay. Returns null when there is nothing to do.
     */
    public static function applyShipped(): ?bool
    {
        $path = base_path(self::SHIPPED);
        if (! is_file($path)) {
            return null;
        }
        try {
            $json = Crypt::decryptString(trim((string) file_get_contents($path)));
            $data = json_decode($json, true);
            $hash = hash('sha256', $json);
            if (is_array($data) && Setting::get('mail_shipped') !== $hash) {
                $data = array_filter(array_intersect_key($data, array_flip(self::SHIPPED_KEYS)), fn ($v) => $v !== null && $v !== '');
                self::save($data, null);
                Setting::put('mail_shipped', $hash, null);
                Cache::forget(MailCenter::LAST_ERROR_KEY);
                app(ActivityLogger::class)->log('system.mail_updated', null, new: [
                    'from' => 'upload', 'host' => $data['host'] ?? null,
                    'account_address' => $data['account_address'] ?? null, 'info_address' => $data['info_address'] ?? null,
                    'account_password_changed' => isset($data['account_password']), 'info_password_changed' => isset($data['info_password']),
                ]);
            }
            @unlink($path);

            return true;
        } catch (DecryptException) {
            // Sealed with another APP_KEY: say so once, then drop the file.
            Log::warning('Email settings in the upload could not be read: APP_KEY differs from deploy/hosting.env.');
            try {
                app(Notifier::class)->send('system.mail_update_failed', 'Email settings in the update were not applied', 'They were sealed with a different APP_KEY. Set the mailboxes in Email settings instead.', '/support', [Role::Developer]);
            } catch (Throwable) {
            }
            @unlink($path);

            return false;
        } catch (Throwable $e) {
            report($e); // e.g. the settings table is not there yet: try again next request

            return false;
        }
    }

    /** Forget what was saved in the app, so the server's .env settings apply again. */
    public static function reset(?int $userId): void
    {
        $saved = self::saved();
        self::store(isset($saved['events']) ? ['events' => $saved['events']] : [], $userId);
    }

    /** Where each value comes from: "saved" in the app, or the server's "env". @return array<string, string> */
    public static function sources(): array
    {
        $saved = self::saved();
        $out = [];
        foreach (['host', 'port', 'encryption', 'from_name', 'account_address', 'account_password', 'info_address', 'info_password'] as $key) {
            $out[$key] = filled($saved[$key] ?? null) ? 'saved' : 'env';
        }

        return $out;
    }

    /**
     * Sign in to the mail server with one mailbox, without sending anything.
     *
     * @return array{ok: bool, sender: string, address: string, message: string, server: string|null}
     */
    public static function check(string $sender): array
    {
        $c = self::current();
        if ($sender === 'relay') {
            $out = fn (bool $ok, string $message, ?string $server = null) => ['ok' => $ok, 'sender' => 'relay', 'address' => $c['relay_username'], 'message' => $message, 'server' => $server];
            if (! self::relayReady()) {
                return $out(false, 'Not set up: fill in the email service server, its login and its key.');
            }
            $raw = self::login(self::relayServer($c), $c['relay_username'], $c['relay_password']);
            if ($raw === null) {
                return $out(true, "Signed in to {$c['relay_host']}. Every email now goes out through this service.");
            }
            preg_match('/"(5\d\d [^"]+)"/', $raw, $m);

            return $out(false, self::isWrongPassword($raw)
                ? "The email service says the login or key is wrong. Copy the SMTP login and SMTP key again from the service's SMTP page."
                : self::explain($raw, $c['relay_username'], $c['relay_host'], $c['relay_port']), $m[1] ?? mb_substr($raw, 0, 200));
        }
        $address = $c[$sender.'_address'];
        $out = fn (bool $ok, string $message, ?string $server = null) => ['ok' => $ok, 'sender' => $sender, 'address' => $address, 'message' => $message, 'server' => $server];
        if ($c['host'] === '' || $address === '' || $c[$sender.'_password'] === '') {
            return $out(false, 'Not set up: fill in the mail server, the address and the password.');
        }
        $raw = self::login($c, $address, $c[$sender.'_password']);
        if ($raw === null) {
            return $out(true, "Signed in to {$c['host']} as {$address}. Email from this mailbox will work.");
        }
        preg_match('/"(5\d\d [^"]+)"/', $raw, $m);

        return $out(false, self::explain($raw, $address, $c['host'], $c['port']), $m[1] ?? mb_substr($raw, 0, 200));
    }

    /**
     * Before a new mailbox password is saved: sign in with it. When the mail
     * server says it is wrong, it is not saved, so a working password is
     * never replaced by a wrong one (for example one the browser filled in
     * by itself). A server that cannot be reached does not stop the save.
     *
     * @param  array<string, mixed>  $data  what the screen sends
     * @return array<string, string> field => why it was refused
     */
    public static function refused(array $data): array
    {
        $c = self::current();
        foreach (['host', 'port', 'encryption', 'account_address', 'info_address'] as $key) {
            if (filled($data[$key] ?? null)) {
                $c[$key] = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
            }
        }
        $c['port'] = (int) $c['port'];
        $out = [];
        foreach (self::SENDERS as $sender) {
            $password = is_string($data[$sender.'_password'] ?? null) ? trim($data[$sender.'_password'], " \t\n\r\0\x0B") : '';
            $address = (string) $c[$sender.'_address'];
            if ($password === '' || $c['host'] === '' || $address === '') {
                continue;
            }
            $raw = self::login($c, $address, $password);
            if ($raw !== null && self::isWrongPassword($raw)) {
                $out[$sender.'_password'] = "Not saved: the mail server says this password is wrong for {$address}. The password that was saved before is kept. Type the password set in cPanel → Email Accounts → Manage.";
            }
        }
        $key = is_string($data['relay_password'] ?? null) ? trim($data['relay_password']) : '';
        foreach (['relay_host', 'relay_port', 'relay_encryption', 'relay_username'] as $k) {
            if (filled($data[$k] ?? null)) {
                $c[$k] = is_string($data[$k]) ? trim($data[$k]) : $data[$k];
            }
        }
        if ($key !== '' && $c['relay_host'] !== '' && $c['relay_username'] !== '') {
            $raw = self::login(self::relayServer($c), (string) $c['relay_username'], $key);
            if ($raw !== null && self::isWrongPassword($raw)) {
                $out['relay_password'] = 'Not saved: the email service says this login or key is wrong. Copy the SMTP login and SMTP key again from its SMTP page.';
            }
        }

        return $out;
    }

    /** Replaces the real mail-server sign-in in tests: fn (array $settings, string $address, string $password): ?string error. */
    public static ?\Closure $probe = null;

    /**
     * Mailer config for the email service: its own login and key, the site's
     * name in the greeting.
     *
     * @return array<string, mixed>
     */
    public static function relayConfig(array $c): array
    {
        return [
            'name' => 'shopstock-relay',
            'transport' => 'smtp',
            'scheme' => $c['relay_encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $c['relay_host'],
            'port' => (int) $c['relay_port'],
            'username' => $c['relay_username'],
            'password' => $c['relay_password'],
            'timeout' => 20,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost',
            'auto_tls' => true,
        ];
    }

    /** The email service's server, in the shape login() takes. */
    private static function relayServer(array $c): array
    {
        return ['host' => $c['relay_host'], 'port' => (int) $c['relay_port'], 'encryption' => $c['relay_encryption']];
    }

    /** Sign in and out; null when it worked, else the server's error. */
    private static function login(array $c, string $address, string $password): ?string
    {
        if (self::$probe !== null) {
            return (self::$probe)($c, $address, $password);
        }
        if (app()->environment('testing')) {
            return null; // tests never reach a real mail server
        }
        $transport = new EsmtpTransport($c['host'], (int) $c['port'], $c['encryption'] === 'ssl');
        if ($c['encryption'] === 'none') {
            $transport->setAutoTls(false);
        }
        $transport->setUsername($address);
        $transport->setPassword($password);
        $transport->getStream()->setTimeout(15);
        try {
            $transport->start();
            $transport->stop();

            return null;
        } catch (Throwable $e) {
            return preg_replace('/\s+/', ' ', $e->getMessage()) ?? 'error';
        }
    }

    private static function isWrongPassword(string $error): bool
    {
        return str_contains($error, '535') || stripos($error, 'authenticat') !== false;
    }

    /** A mail server's error in words the developer can act on. */
    public static function explain(string $error, string $address = '', string $host = '', int $port = 0): string
    {
        $who = $address !== '' ? " for {$address}" : '';

        return match (true) {
            self::isWrongPassword($error) => "The mail server says the password is wrong{$who}. In cPanel → Email Accounts → Manage, set a new password for this mailbox, then type that same password here (not a copied code or key).",
            stripos($error, 'Connection could not be established') !== false || stripos($error, 'timed out') !== false || stripos($error, 'Connection refused') !== false => "Could not reach {$host} on port {$port}. Check the server name, and try port 465 with SSL or 587 with TLS.",
            stripos($error, 'certificate') !== false || stripos($error, 'SSL') !== false => 'Secure connection failed. Try the other security option (SSL 465 / TLS 587).',
            str_contains($error, '550') || str_contains($error, '553') => "The mail server would not send from {$address}. The \"from\" address must be this same mailbox.",
            default => 'The email could not be sent. '.mb_substr($error, 0, 160),
        };
    }

    public static function ready(string $sender): bool
    {
        $c = self::current();

        return $c['host'] !== '' && $c[$sender.'_address'] !== '' && $c[$sender.'_password'] !== '';
    }

    public static function enabled(string $event): bool
    {
        return (bool) (self::current()['events'][$event] ?? true);
    }

    /**
     * Mailer config for Mail::build(). Falls back to the other mailbox when
     * one is not set up, and to the log (no real email) when neither is.
     *
     * @return array{config: array<string, mixed>, address: string, name: string}
     */
    public static function mailer(string $sender, bool $direct = false): array
    {
        $c = self::current();
        $address = $c[$sender.'_address'] ?: ($c[($sender === 'account' ? 'info' : 'account').'_address'] ?: '');
        // Through the email service: trusted by inboxes, from the same address.
        if (! $direct && $address !== '' && self::relayReady() && ! app()->environment('testing')) {
            return ['config' => self::relayConfig($c), 'address' => $address, 'name' => $c['from_name'], 'relay' => true];
        }
        if (! self::ready($sender)) {
            $other = $sender === 'account' ? 'info' : 'account';
            $sender = self::ready($other) ? $other : $sender;
        }
        $address = $c[$sender.'_address'] ?: 'no-reply@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');

        if (! self::ready($sender) || app()->environment('testing')) {
            return ['config' => ['transport' => app()->environment('testing') ? 'array' : 'log', 'name' => 'shopstock-'.$sender], 'address' => $address, 'name' => $c['from_name']];
        }

        return [
            'config' => [
                'name' => 'shopstock-'.$sender,
                'transport' => 'smtp',
                'scheme' => $c['encryption'] === 'ssl' ? 'smtps' : 'smtp',
                'host' => $c['host'],
                'port' => $c['port'],
                'username' => $c[$sender.'_address'],
                'password' => $c[$sender.'_password'],
                'timeout' => 20,
                // Greet the mail server with the site's own name, not [127.0.0.1]: filters score that as spam.
                'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost',
                'auto_tls' => $c['encryption'] !== 'none',
            ],
            'address' => $address,
            'name' => $c['from_name'],
        ];
    }

    public const COLUMNS = ['host', 'port', 'encryption', 'from_name', 'account_address', 'account_password', 'info_address', 'info_password', 'relay_host', 'relay_port', 'relay_encryption', 'relay_username', 'relay_password'];

    /**
     * What is saved (table mail_settings, row 1; empty columns left out).
     * Before that table exists: the old settings → mail value.
     *
     * @return array<string, mixed>
     */
    private static function saved(): array
    {
        if (! self::hasTable()) {
            return (array) (Setting::get('mail') ?? []);
        }
        $r = DB::table('mail_settings')->where('id', 1)->first();
        $out = [];
        foreach (self::COLUMNS as $c) {
            if ($r && $r->{$c} !== null && $r->{$c} !== '') {
                $out[$c] = in_array($c, ['port', 'relay_port'], true) ? (int) $r->{$c} : $r->{$c};
            }
        }
        if ($r && $r->events) {
            $out['events'] = (array) json_decode((string) $r->events, true);
        }

        return $out;
    }

    /** @param array<string, mixed> $saved */
    private static function store(array $saved, ?int $userId): void
    {
        if (! self::hasTable()) {
            Setting::put('mail', $saved, $userId);

            return;
        }
        $values = ['events' => isset($saved['events']) ? json_encode($saved['events']) : null, 'updated_by' => $userId, 'updated_at' => now()];
        foreach (self::COLUMNS as $c) {
            $values[$c] = $saved[$c] ?? null;
        }
        DB::table('mail_settings')->updateOrInsert(['id' => 1], $values);
    }

    private static function hasTable(): bool
    {
        return Schema::hasTable('mail_settings');
    }

    /**
     * A saved password, decrypted. One typed straight into the column (e.g.
     * in phpMyAdmin) is plain text: it is used as it is and encrypted in
     * place, so it does not stay readable in the database.
     */
    private static function secret(mixed $value, string $column): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            if (self::looksSealed($value)) {
                return null; // Sealed with another APP_KEY: type it again.
            }
            $plain = trim($value);
            if (self::hasTable()) {
                try {
                    DB::table('mail_settings')->where('id', 1)->where($column, $value)->update([$column => Crypt::encryptString($plain), 'updated_at' => now()]);
                } catch (Throwable $e) {
                    report($e);
                }
            }

            return $plain;
        }
    }

    /** Laravel's encrypted text: base64 of {"iv":…,"value":…,"mac":…}. */
    private static function looksSealed(string $value): bool
    {
        $json = base64_decode($value, true);
        $d = is_string($json) ? json_decode($json, true) : null;

        return is_array($d) && isset($d['iv'], $d['value'], $d['mac']);
    }
}
