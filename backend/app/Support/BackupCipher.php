<?php

namespace App\Support;

use RuntimeException;

/**
 * Authenticated streaming encryption for backup files
 * (libsodium secretstream, XChaCha20-Poly1305).
 *
 * File layout: "SSBK1" | 24-byte stream header | chunks, each a 4-byte
 * big-endian length followed by the encrypted chunk. The last chunk carries
 * the FINAL tag, so a truncated or edited file is always rejected.
 */
final class BackupCipher
{
    private const MAGIC = 'SSBK1';

    private const CHUNK = 1024 * 1024;

    public function __construct(private readonly string $key)
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('The backup key must be 32 bytes (BACKUP_KEY, base64).');
        }
    }

    public static function fromConfig(): self
    {
        $encoded = (string) config('shopstock.backup.key');
        if ($encoded === '') {
            throw new RuntimeException('BACKUP_KEY is not set. Run: php artisan shopstock:backup-key');
        }
        $key = base64_decode(preg_replace('/^base64:/', '', $encoded), true);
        if ($key === false) {
            throw new RuntimeException('BACKUP_KEY is not valid base64.');
        }

        return new self($key);
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    public function encryptFile(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('Cannot open backup files for encryption.');
        }
        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key);
            fwrite($out, self::MAGIC.$header);
            $chunk = fread($in, self::CHUNK);
            do {
                $next = feof($in) ? '' : fread($in, self::CHUNK);
                $final = $next === '' || $next === false;
                $cipher = sodium_crypto_secretstream_xchacha20poly1305_push(
                    $state, (string) $chunk, '',
                    $final ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE,
                );
                fwrite($out, pack('N', strlen($cipher)).$cipher);
                $chunk = $next;
            } while (! $final);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decryptFile(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('Cannot open backup files for decryption.');
        }
        try {
            if (fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('This is not a ShopStock backup file.');
            }
            $header = fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) $header, $this->key);
            $finished = false;
            while (! $finished) {
                $len = fread($in, 4);
                if ($len === false || strlen($len) !== 4) {
                    throw new RuntimeException('The backup file is incomplete (cut off).');
                }
                $cipher = fread($in, unpack('N', $len)[1]);
                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, (string) $cipher);
                if ($result === false) {
                    throw new RuntimeException('The backup cannot be decrypted: wrong key or the file was changed.');
                }
                [$plain, $tag] = $result;
                fwrite($out, $plain);
                $finished = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }
            if (fread($in, 1) !== '') {
                throw new RuntimeException('The backup file has extra data after the end.');
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($target);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        } finally {
            fclose($in);
            if (is_resource($out)) {
                fclose($out);
            }
        }
    }
}
