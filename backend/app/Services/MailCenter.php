<?php

namespace App\Services;

use App\Mail\ShopMail;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Every email ShopStock sends goes through here. Account emails (welcome,
 * approval, sign-in alert, password code) come from the "account" mailbox;
 * reports, exports and news from the "info" mailbox (MailSettings).
 *
 * Automatic emails are sent after the answer has gone back to the phone, so
 * a slow mail server never slows the app; a failed email is logged and
 * shown to the developer, never to the customer.
 */
class MailCenter
{
    public const LAST_ERROR_KEY = 'shopstock:mail:last_error';

    public const LAST_SENT_KEY = 'shopstock:mail:last_sent';

    /* ---------------------------------------------------------------- *
     * Account emails
     * ---------------------------------------------------------------- */

    public function welcome(User $user, bool $pending): void
    {
        if (! MailSettings::enabled('welcome')) {
            return;
        }
        $this->later('account', $user->email, $this->mail(
            $pending ? 'Your ShopStock account is waiting for approval' : 'Welcome to ShopStock',
            $pending ? "Thanks for signing up, {$this->first($user)}" : "Welcome, {$this->first($user)}!",
            $pending
                ? ['We have your sign-up. Support will check it and let you know by email when you can sign in.']
                : ['Your shop is ready. Add the goods you have, then start selling — the stock goes down by itself.'],
            button: $pending ? null : ['label' => 'Open ShopStock', 'url' => $this->appUrl()],
            after: ['Sign in with your phone number or this email address.'],
        ));
    }

    public function approved(User $user): void
    {
        if (! MailSettings::enabled('approved')) {
            return;
        }
        $this->later('account', $user->email, $this->mail(
            'You can now sign in to ShopStock',
            "Good news, {$this->first($user)}",
            ['Your account has been approved. You can sign in now with your phone number or email and your password.'],
            button: ['label' => 'Sign in', 'url' => $this->appUrl('login')],
        ));
    }

    public function loginAlert(User $user, ?string $device, ?string $ip): void
    {
        if (! MailSettings::enabled('login_alert') || ! $user->wantsEmail('login_alert')) {
            return;
        }
        $this->later('account', $user->email, $this->mail(
            'New sign-in to your ShopStock account',
            'You just signed in',
            ["Hello {$this->first($user)}, someone signed in to your account."],
            rows: [['When', now()->format('j M Y, g:i a')], ['Device', $this->device($device)], ['Network', (string) $ip]],
            after: ['Was this you? Then there is nothing to do.', 'Not you? Change your password at once (More → Change password) or contact support.'],
        ));
    }

    public function resetCode(User $user, string $code, int $minutes): void
    {
        // Always sent (it was asked for), and sent now: the person is waiting for it.
        $this->send('account', $user->email, $this->mail(
            "{$code} is your ShopStock reset code",
            'Reset your password',
            ["Hello {$this->first($user)}, use this code in the app to choose a new password."],
            code: $code,
            after: ["The code works for {$minutes} minutes and only once.", 'Did not ask for it? Ignore this email — your password stays the same.'],
        ));
    }

    public function passwordChanged(User $user): void
    {
        if (! MailSettings::enabled('password_changed')) {
            return;
        }
        $this->later('account', $user->email, $this->mail(
            'Your ShopStock password was changed',
            'Password changed',
            ["Hello {$this->first($user)}, the password for your account was just changed and other phones were signed out."],
            after: ['Not you? Contact support at once.'],
        ));
    }

    /** Out-of-stock alert to the shop owner(s) who want stock emails. */
    public function outOfStock(string $productName): void
    {
        if (! MailSettings::enabled('low_stock')) {
            return;
        }
        $owners = User::query()->where('role', \App\Enums\Role::Seller->value)->where('is_active', true)->whereNull('removed_at')->get()
            ->filter(fn (User $u) => $u->wantsEmail('stock'));
        foreach ($owners as $owner) {
            $this->later('info', $owner->email, $this->mail(
                "{$productName} is out of stock",
                "{$productName} is finished",
                ['It cannot be sold until you add stock. Open ShopStock → Stock → Add stock when new goods arrive.'],
                button: ['label' => 'Open ShopStock', 'url' => $this->appUrl('receive')],
            ));
        }
    }

    /**
     * "What's new" from the developer to everyone who wants news.
     *
     * @return int how many people it went to
     */
    public function news(string $subject, string $body): int
    {
        $people = User::query()->where('is_active', true)->whereNull('removed_at')->get()
            ->filter(fn (User $u) => $u->wantsEmail('news') && $this->deliverable($u->email));
        foreach ($people as $user) {
            $this->later('info', $user->email, $this->mail(
                $subject,
                $subject,
                array_values(array_filter(array_map('trim', preg_split('/\n{2,}/', $body) ?: []))),
                button: ['label' => 'Open ShopStock', 'url' => $this->appUrl()],
                after: ['Update the app when it asks you to, to get the new features.'],
            ));
        }

        return $people->count();
    }

    /* ---------------------------------------------------------------- *
     * Building and sending
     * ---------------------------------------------------------------- */

    /**
     * @param  list<string>  $lines
     * @param  array{label: string, url: string}|null  $button
     * @param  list<array{0: string, 1: string}>  $rows
     * @param  list<string>  $after
     */
    public function mail(string $subject, string $heading, array $lines = [], ?string $code = null, ?array $button = null, array $rows = [], array $after = []): ShopMail
    {
        return new ShopMail($subject, $heading, $lines, $code, $button, $rows, $after, (string) (Setting::get('business_name') ?: 'ShopStock'));
    }

    /** Send after the response has gone back (automatic emails). */
    public function later(string $sender, string|array $to, ShopMail $mail): void
    {
        // One drain per app (terminating callbacks are never removed).
        $app = app();
        if (self::$hookedApp !== spl_object_id($app)) {
            self::$hookedApp = spl_object_id($app);
            self::$queue = [];
            $app->terminating(fn () => $this->flush());
        }
        self::$queue[] = [$sender, $to, $mail];
    }

    /** Send everything waiting (runs after the response). */
    public function flush(): void
    {
        while (($item = array_shift(self::$queue)) !== null) {
            $this->send(...$item);
        }
    }

    /** @var list<array{0: string, 1: string|array<int, string>, 2: ShopMail}> */
    private static array $queue = [];

    private static ?int $hookedApp = null;

    /**
     * Send now. Returns null when sent, or a short error for the screen.
     *
     * @param  string|list<string>  $to
     */
    public function send(string $sender, string|array $to, ShopMail $mail): ?string
    {
        $to = array_values(array_filter((array) $to, fn ($a) => $this->deliverable((string) $a)));
        if ($to === []) {
            return null;
        }
        $setup = MailSettings::mailer($sender);
        $mail->from($setup['address'], $setup['name']);

        try {
            if (app()->environment('testing')) {
                Mail::to($to)->send($mail);
            } else {
                Mail::build($setup['config'])->to($to)->send($mail);
            }
            Cache::put(self::LAST_SENT_KEY, ['at' => now()->toIso8601String(), 'subject' => $mail->subjectLine, 'via' => $setup['config']['transport']], now()->addDays(30));

            return null;
        } catch (Throwable $e) {
            $error = $this->explain($e);
            Log::warning('ShopStock email failed: '.$e->getMessage(), ['subject' => $mail->subjectLine]);
            Cache::put(self::LAST_ERROR_KEY, ['at' => now()->toIso8601String(), 'subject' => $mail->subjectLine, 'error' => $error], now()->addDays(30));

            return $error;
        }
    }

    /** Demo and reserved addresses never get real email. */
    private function deliverable(string $address): bool
    {
        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        return app()->environment('testing') || ! preg_match('/\.(test|invalid|example|localhost)$/i', $address);
    }

    private function explain(Throwable $e): string
    {
        $m = $e->getMessage();

        return match (true) {
            str_contains($m, '535') || stripos($m, 'authenticat') !== false => 'The mail server refused the email address or password.',
            stripos($m, 'Connection could not be established') !== false || stripos($m, 'timed out') !== false => 'Could not reach the mail server. Check the server name and port.',
            stripos($m, 'certificate') !== false || stripos($m, 'SSL') !== false => 'Secure connection failed. Try the other security option (SSL 465 / TLS 587).',
            default => 'The email could not be sent. '.mb_substr($m, 0, 160),
        };
    }

    private function first(User $user): string
    {
        return explode(' ', trim($user->name))[0] ?: $user->name;
    }

    private function device(?string $device): string
    {
        $d = trim((string) $device);

        return $d === '' ? 'A phone' : mb_substr($d, 0, 60);
    }

    public function appUrl(string $path = ''): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }
}
