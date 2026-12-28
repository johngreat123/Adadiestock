<?php

/*
| ShopStock operations settings: backups, off-site copies and the
| production security checklist. Every value comes from .env.
*/
return [

    'backup' => [
        // 32-byte key, base64. Generate with: php artisan shopstock:backup-key
        // Keep a copy OFF the server (password manager): without it no
        // backup can be restored.
        'key' => env('BACKUP_KEY'),

        // Where encrypted backups are written on this server.
        'local_path' => env('BACKUP_LOCAL_PATH', storage_path('app/backups')),

        // A second copy off the server. Either a folder that is synced
        // elsewhere (rclone / Google Drive / Dropbox / a mounted drive) …
        'offsite_path' => env('BACKUP_OFFSITE_PATH'),
        // … or any Laravel filesystem disk (e.g. "s3" once its package is installed).
        'offsite_disk' => env('BACKUP_OFFSITE_DISK'),

        // How many backups to keep in each place (one per day by default).
        'keep' => (int) env('BACKUP_KEEP', 30),

        // auto = mysqldump when the server allows it, else a pure-PHP dump
        // (shared hosting). Force with: mysqldump | php
        'method' => env('BACKUP_METHOD', 'auto'),

        // Database client tools (XAMPP: /Applications/XAMPP/xamppfiles/bin/mysqldump).
        'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
        'mysql' => env('BACKUP_MYSQL', 'mysql'),
    ],

    // Attack protection (see App\Services\Firewall).
    'firewall' => [
        'enabled' => (bool) env('FIREWALL_ENABLED', true),
        // Your own addresses that must never be blocked (comma-separated).
        'allow_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('FIREWALL_ALLOW_IPS', ''))))),
        // Failed sign-ins from one address within 15 minutes before it is blocked …
        'login_failures_per_ip' => (int) env('FIREWALL_LOGIN_FAILURES', 15),
        // … for this many minutes.
        'login_ban_minutes' => (int) env('FIREWALL_LOGIN_BAN_MINUTES', 60),
        // Attack probes within an hour before a ban, and its length (hacking tools: banned at once).
        'strikes' => 3,
        'ban_hours' => (int) env('FIREWALL_BAN_HOURS', 24),
    ],

    // Used only by `shopstock:install` (terminal). The browser sign-up needs
    // no code: it is open until the owner has registered, then closes.
    'setup_token' => env('SETUP_TOKEN'),

    // Live notifications: how long one stream connection stays open (the
    // phone reconnects right after). Short = fewer busy PHP workers.
    'notifications' => [
        'stream_seconds' => (int) env('NOTIFY_STREAM_SECONDS', 25),
        'keep_days' => 60,
    ],

    // The developer's email to everyone (or to chosen people): at most this
    // many in one go. Shared hosting limits emails per hour (cPanel: often
    // 100-500), so keep this at or under that limit.
    'bulk_mail' => [
        'max_per_send' => (int) env('MAIL_MAX_PER_SEND', 300),
    ],

    // A new shop starts with the developer's ready-made categories (Developer
    // tools → Categories for every shop).
    'shops' => [
        'starter_categories' => (bool) env('SHOP_STARTER_CATEGORIES', true),
    ],

    // Everyone who signs up can sign in at once; at most this many sign-ups an hour.
    'signup' => [
        'max_per_hour' => (int) env('SIGNUP_MAX_PER_HOUR', 30),
    ],

    // The developer (support) login, built in: created automatically when
    // the owner registers. The password is hashed when the account is made.
    'developer' => [
        'name' => env('DEVELOPER_NAME', 'John Seglah'),
        'email' => env('DEVELOPER_EMAIL'),
        'password' => env('DEVELOPER_PASSWORD'),
    ],

    // Email (SMTP). Two mailboxes on the same server: "account" sends
    // sign-up, sign-in and password-code emails; "info" sends reports,
    // exports and news. The developer can change all of it in the app
    // (Support → Email), which overrides these values.
    'mail' => [
        'host' => env('MAIL_HOST'),
        'port' => (int) env('MAIL_PORT', 465),
        'encryption' => env('MAIL_ENCRYPTION', 'ssl'), // ssl (465) or tls (587)
        'account_address' => env('MAIL_ACCOUNT_ADDRESS'),
        'account_password' => env('MAIL_ACCOUNT_PASSWORD'),
        'info_address' => env('MAIL_INFO_ADDRESS'),
        'info_password' => env('MAIL_INFO_PASSWORD'),
        'from_name' => env('MAIL_FROM_NAME', 'ShopStock'),
    ],

    // Behind a reverse proxy / load balancer that terminates HTTPS:
    // TRUSTED_PROXIES=* or a comma-separated list of proxy IPs.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Demo password from the seeders; the security check fails while any
    // account still uses it.
    'demo_password' => 'Shop@2026',
];
