<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Email settings: the SMTP server, two sender mailboxes and which automatic
 * emails go out. Saved in the app by the developer (Support → Email), with
 * the .env values (config shopstock.mail) as the fallback. Passwords are
 * stored encrypted with APP_KEY and never sent back to any phone.
 */
class MailSettings
{
    public const SENDERS = ['account', 'info'];

    /** Automatic emails that can be switched off. */
    public const EVENTS = [
        'welcome' => 'Welcome email after sign-up',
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
        $saved = (array) (Setting::get('mail') ?? []);

        $pick = fn (string $key, mixed $default = null) => filled($saved[$key] ?? null) ? $saved[$key] : ($env[$key] ?? $default);

        return [
            'host' => (string) $pick('host', ''),
            'port' => (int) $pick('port', 465),
            'encryption' => in_array($pick('encryption'), ['ssl', 'tls', 'none'], true) ? $pick('encryption') : 'ssl',
            'from_name' => (string) $pick('from_name', 'ShopStock'),
            'account_address' => (string) $pick('account_address', ''),
            'account_password' => self::secret($saved['account_password'] ?? null) ?? (string) ($env['account_password'] ?? ''),
            'info_address' => (string) $pick('info_address', ''),
            'info_password' => self::secret($saved['info_password'] ?? null) ?? (string) ($env['info_password'] ?? ''),
            'events' => array_merge(array_fill_keys(array_keys(self::EVENTS), true), (array) ($saved['events'] ?? [])),
        ];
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
        unset($c['account_password'], $c['info_password']);
        $c['ready'] = self::ready('account') || self::ready('info');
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
        $saved = (array) (Setting::get('mail') ?? []);
        foreach (['host', 'port', 'encryption', 'from_name', 'account_address', 'info_address'] as $key) {
            if (array_key_exists($key, $data)) {
                $saved[$key] = $data[$key];
            }
        }
        foreach (['account_password', 'info_password'] as $key) {
            if (filled($data[$key] ?? null)) {
                $saved[$key] = Crypt::encryptString((string) $data[$key]);
            }
        }
        if (isset($data['events']) && is_array($data['events'])) {
            $saved['events'] = array_intersect_key(array_map('boolval', $data['events']), self::EVENTS);
        }
        Setting::put('mail', $saved, $userId);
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
    public static function mailer(string $sender): array
    {
        $c = self::current();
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
                'auto_tls' => $c['encryption'] !== 'none',
            ],
            'address' => $address,
            'name' => $c['from_name'],
        ];
    }

    private static function secret(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null; // APP_KEY changed: the developer types it again
        }
    }
}
