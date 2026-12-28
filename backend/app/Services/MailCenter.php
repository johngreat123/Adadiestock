<?php

namespace App\Services;

use App\Enums\Role;
use App\Http\Controllers\Api\V1\AccountController;
use App\Mail\ShopMail;
use App\Models\MailLog;
use App\Models\User;
use App\Support\CurrentShop;
use App\Support\MailSettings;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Every email ShopStock sends goes through here. Account emails (welcome,
 * approval, sign-in alert, password code) come from the "account" mailbox;
 * reports, exports and the developer's own emails from the "info" mailbox (MailSettings).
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

    /**
     * Sent at sign-up. Carries the 6-digit code, so the new person can
     * confirm their email straight away (Settings → Account).
     */
    public function welcome(User $user, ?string $code = null): void
    {
        if (! MailSettings::enabled('welcome')) {
            return;
        }
        $shop = $user->shop?->name;
        $mail = $this->mail(
            "Welcome to ShopStock, {$this->first($user)}",
            "Welcome, {$this->first($user)}!",
            array_values(array_filter([
                $shop ? "Your shop \u{201C}{$shop}\u{201D} is ready. Add the goods you have, then start selling: the stock goes down by itself." : 'Your account is ready. Open ShopStock and name your shop to start.',
                $code ? 'To confirm your email address, type this code in ShopStock (More → Settings → My account):' : null,
            ])),
            code: $code,
            button: ['label' => 'Open ShopStock', 'url' => $this->appUrl()],
            after: array_values(array_filter([
                $code ? 'The code works for '.AccountController::MINUTES.' minutes. The app can send a new one at any time.' : null,
                'Sign in with your phone number or this email address.',
                'Did not sign up? Ignore this email or reply to tell us.',
            ])),
        );
        $mail->shop = $shop ?: 'ShopStock';
        $this->later('account', $user->email, $mail);
    }

    /** Tells the support mailbox (the account address, e.g. it@) that someone signed up. */
    public function signupAlert(User $user, ?string $ip): void
    {
        if (! MailSettings::enabled('signup_alert')) {
            return;
        }
        $c = MailSettings::current();
        $to = $c['account_address'] ?: $c['info_address'];
        if (! filled($to) || mb_strtolower((string) $to) === mb_strtolower((string) $user->email)) {
            return;
        }
        $mail = $this->mail(
            "New sign-up: {$user->name}",
            'Someone signed up',
            ["{$user->name} created a ShopStock account and can use it now."],
            rows: [
                ['Name', $user->name],
                ['Email', (string) $user->email],
                ['Phone', (string) ($user->phone ?: '—')],
                ['Shop', (string) ($user->shop?->name ?: 'Not named yet')],
                ['When', now()->timezone(config('app.timezone'))->format('j M Y, g:i a')],
                ['Network', (string) ($ip ?: '—')],
            ],
            button: ['label' => 'See users', 'url' => $this->appUrl('support#users')],
            after: ['Not expected? Block the account or hide the shop in Developer tools.'],
        );
        $mail->shop = 'ShopStock';
        $this->later('account', $to, $mail);
    }

    /**
     * An email from the developer to one person. Only to a confirmed
     * address, so it never goes to a mistyped stranger. Each person gets
     * their own copy that greets them by name (never a long "To:" or Bcc list,
     * which inboxes treat as spam).
     *
     * $bulk: part of a message to everyone: it says how to stop these emails
     * and carries the unsubscribe header. $now = false: sent after the
     * answer has gone back (the rest of a message to many people).
     *
     * @return string|null null when sent (or queued), else a short error
     */
    public function direct(User $user, string $subject, string $body, bool $bulk = false, bool $now = true): ?string
    {
        $after = ["Hello {$this->first($user)}, this message is from ShopStock support. Reply to this email to answer."];
        if ($bulk) {
            $after[] = 'No more emails like this? Turn off "News from ShopStock" in the app: More → Email & notifications.';
        }
        $mail = $this->mail(
            $subject,
            $subject,
            array_values(array_filter(array_map('trim', preg_split('/\r?\n\s*\r?\n/', $body) ?: []))) ?: [$body],
            button: ['label' => 'Open ShopStock', 'url' => $this->appUrl()],
            after: $after,
        );
        $mail->shop = $user->shop?->name ?: 'ShopStock';
        $mail->automatic = false;
        $mail->bulk = $bulk;
        if (! $now) {
            $this->later('info', (string) $user->email, $mail);

            return null;
        }

        return $this->send('info', (string) $user->email, $mail);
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

    /** The 6-digit code that confirms this email address belongs to the person. */
    public function verifyCode(User $user, string $code, int $minutes): ?string
    {
        return $this->send('account', $user->email, $this->mail(
            "{$code} is your ShopStock email code",
            'Confirm your email',
            ["Hello {$this->first($user)}, type this code in ShopStock to confirm your email address."],
            code: $code,
            after: ["The code works for {$minutes} minutes and only once.", 'Once confirmed you can send reports by email, export your data and close your account.', 'Did not ask for it? Ignore this email.'],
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
        $owners = User::query()->where('role', Role::Seller->value)->where('is_active', true)->whereNull('removed_at')
            ->when(CurrentShop::active(), fn ($q) => $q->where('shop_id', CurrentShop::id()))->get()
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
        return new ShopMail($subject, $heading, $lines, $code, $button, $rows, $after, CurrentShop::name());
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
        if (count(self::$queue) > 3) {
            // A message to many people: the phone already has its answer, so
            // keep going even if PHP's time limit or a closed tab would stop it.
            ignore_user_abort(true);
            @set_time_limit(0);
        }
        $failedInARow = 0;
        while (($item = array_shift(self::$queue)) !== null) {
            if ($failedInARow >= self::STOP_AFTER_FAILURES) {
                // The mail server keeps refusing (hourly limit, blocked login):
                // hammering it makes it worse. The rest is logged as not sent.
                [$sender, $to, $mail] = $item;
                $this->record($sender, (string) MailSettings::mailer($sender)['address'], array_values((array) $to), $mail, 'failed',
                    "Not sent: the mail server refused the {$failedInARow} emails before this one, so sending stopped. Check Email settings, then send again.");

                continue;
            }
            $failedInARow = $this->send(...$item) === null ? 0 : $failedInARow + 1;
        }
        self::$mailers = [];
    }

    /** A message to many people stops after this many refused emails in a row. */
    public const STOP_AFTER_FAILURES = 3;

    /** @var array<string, Mailer> one open connection per mail server, while sending */
    private static array $mailers = [];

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
        $error = $this->deliver($sender, $to, $mail);
        // The email service refused (limit reached, key changed): the mailbox's own server sends it.
        if ($error !== null && MailSettings::relayReady() && MailSettings::ready($sender)) {
            $error = $this->deliver($sender, $to, $mail, direct: true);
        }
        // One mailbox refused (wrong password, blocked): try the other one before giving up.
        $other = $sender === 'account' ? 'info' : 'account';
        if ($error !== null && MailSettings::ready($other) && MailSettings::mailer($other)['address'] !== MailSettings::mailer($sender)['address']) {
            if ($this->deliver($other, $to, $mail, direct: true) === null) {
                return null;
            }
        }

        return $error;
    }

    /** @param list<string> $to */
    private function deliver(string $sender, array $to, ShopMail $mail, bool $direct = false): ?string
    {
        $setup = MailSettings::mailer($sender, $direct);
        $mail->from = []; // from() adds; a retry must not carry two senders
        $mail->from($setup['address'], $setup['name']);
        // Mail sent to many people says how to stop it: inbox providers expect that of bulk mail.
        $mail->unsubscribe = $mail->bulk ? "<mailto:{$setup['address']}?subject=unsubscribe>, <{$this->appUrl('settings')}>" : null;

        try {
            if (app()->environment('testing')) {
                Mail::to($to)->send($mail);
            } else {
                // Reuse the open connection to the same server: many emails, one sign-in.
                $key = md5(serialize($setup['config']));
                $mailer = self::$mailers[$key] ??= Mail::build($setup['config']);
                $mailer->to($to)->send($mail);
            }
            Cache::put(self::LAST_SENT_KEY, ['at' => now()->toIso8601String(), 'subject' => $mail->subjectLine, 'via' => $setup['config']['transport'], 'from' => $setup['address']], now()->addDays(30));
            $sent = $setup['config']['transport'] === 'smtp' || app()->environment('testing');
            $this->record($sender, $setup['address'], $to, $mail, $sent ? 'sent' : 'logged');
            // Email not set up: on the live site that is a failure, never a silent "sent".
            if (! $sent && app()->isProduction()) {
                return 'Email is not set up: the mail server, a mailbox address or its password is missing (Email settings).';
            }

            return null;
        } catch (Throwable $e) {
            unset(self::$mailers[md5(serialize($setup['config']))]); // a broken connection is never reused
            $error = MailSettings::explain($e->getMessage(), $setup['address'], (string) ($setup['config']['host'] ?? ''), (int) ($setup['config']['port'] ?? 0));
            Log::warning('ShopStock email failed: '.$e->getMessage(), ['subject' => $mail->subjectLine, 'from' => $setup['address']]);
            Cache::put(self::LAST_ERROR_KEY, ['at' => now()->toIso8601String(), 'subject' => $mail->subjectLine, 'error' => $error, 'from' => $setup['address']], now()->addDays(30));
            $this->record($sender, $setup['address'], $to, $mail, 'failed', $error);

            return $error;
        }
    }

    /** @param list<string> $to */
    private function record(string $sender, string $from, array $to, ShopMail $mail, string $status, ?string $error = null): void
    {
        try {
            $log = MailLog::query()->create([
                'sender' => $sender, 'from_address' => mb_substr($from, 0, 190), 'to' => array_slice($to, 0, 20),
                'subject' => mb_substr($mail->subjectLine, 0, 200), 'status' => $status,
                'error' => $error ? mb_substr($error, 0, 500) : null, 'attachments' => min(255, count($mail->files)),
            ]);
            if ($log->id % 100 === 0) {
                MailLog::query()->where('created_at', '<', now()->subDays(MailLog::KEEP_DAYS))->delete();
            }
        } catch (Throwable) {
            // The log never stops an email (e.g. before the table exists).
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
