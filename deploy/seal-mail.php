<?php


/*
 * Seals the MAIL_* values of deploy/hosting.env (passed in as environment
 * variables by build-cpanel.sh) with the site's APP_KEY, so the update zip
 * can carry them without the passwords being readable. The server applies
 * them once (App\Support\MailSettings::applyShipped) and deletes the file.
 *
 *   php deploy/seal-mail.php <unused> out/file.enc
 *
 * Needs no packages (any PHP 8 with OpenSSL): it writes the same format as
 * Laravel's Crypt::encryptString (AES-256-CBC + HMAC-SHA256).
 */

$key = (string) getenv('APP_KEY');
if (str_starts_with($key, 'base64:')) {
    $key = base64_decode(substr($key, 7), true);
}
if (! is_string($key) || strlen($key) !== 32) {
    fwrite(STDERR, "APP_KEY in hosting.env is missing or not a 32-byte key; email settings not sealed.\n");
    exit(1);
}

$settings = array_filter([
    'host' => getenv('MAIL_HOST') ?: null,
    'port' => getenv('MAIL_PORT') ? (int) getenv('MAIL_PORT') : null,
    'encryption' => getenv('MAIL_ENCRYPTION') ?: null,
    'from_name' => getenv('MAIL_FROM_NAME') ?: null,
    'account_address' => getenv('MAIL_ACCOUNT_ADDRESS') ?: null,
    'account_password' => getenv('MAIL_ACCOUNT_PASSWORD') ?: null,
    'info_address' => getenv('MAIL_INFO_ADDRESS') ?: null,
    'info_password' => getenv('MAIL_INFO_PASSWORD') ?: null,
], fn ($v) => $v !== null);

$iv = random_bytes(16);
$value = openssl_encrypt(json_encode($settings, JSON_UNESCAPED_SLASHES), 'aes-256-cbc', $key, 0, $iv);
if ($value === false) {
    fwrite(STDERR, "Encryption failed; email settings not sealed.\n");
    exit(1);
}
$iv = base64_encode($iv);
$mac = hash_hmac('sha256', $iv.$value, $key);
$sealed = base64_encode(json_encode(['iv' => $iv, 'value' => $value, 'mac' => $mac, 'tag' => ''], JSON_UNESCAPED_SLASHES));
file_put_contents($argv[2], $sealed);
chmod($argv[2], 0600);
echo '  sealed: '.implode(', ', array_map(fn ($k) => str_contains($k, 'password') ? "$k (hidden)" : $k, array_keys($settings)))."\n";
