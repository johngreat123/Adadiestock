<?php

namespace App\Support;

/**
 * The code inside a share link and its QR code. It is encrypted and sealed
 * (AES-256-GCM with a key made from the app key), so the link shows nothing
 * about who shared it, and a changed or made-up code is refused.
 * 36 bytes → 48 characters: short enough for a clear QR code.
 */
final class InviteToken
{
    public static function make(int $userId): string
    {
        $nonce = random_bytes(12);
        $plain = pack('NN', $userId, intdiv(time(), 86400)); // who, and the day it was made
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag, 'shopstock-invite-v1', 16);

        return rtrim(strtr(base64_encode($nonce.$cipher.$tag), '+/', '-_'), '=');
    }

    /** The user id inside, or null when the code is not genuine. */
    public static function read(?string $token): ?int
    {
        if (! is_string($token) || ! preg_match('/^[A-Za-z0-9_-]{48}$/', $token)) {
            return null;
        }
        $raw = base64_decode(strtr($token, '-_', '+/'), true);
        if ($raw === false || strlen($raw) !== 36) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 12, 8), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 20, 16), 'shopstock-invite-v1');
        if ($plain === false || strlen($plain) !== 8) {
            return null;
        }
        $id = unpack('Nid/Nday', $plain)['id'];

        return $id > 0 ? $id : null;
    }

    private static function key(): string
    {
        $appKey = (string) config('app.key');
        if (str_starts_with($appKey, 'base64:')) {
            $appKey = (string) base64_decode(substr($appKey, 7));
        }

        return hash_hmac('sha256', 'shopstock-invite-links', $appKey, true);
    }
}
