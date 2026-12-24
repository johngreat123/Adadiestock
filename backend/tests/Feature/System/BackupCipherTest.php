<?php

use App\Support\BackupCipher;

function cipherFiles(): array
{
    $dir = sys_get_temp_dir().'/ssbk-'.bin2hex(random_bytes(4));
    mkdir($dir);

    return [$dir.'/plain', $dir.'/enc', $dir.'/out'];
}

it('encrypts and decrypts a file of several chunks exactly', function () {
    [$plain, $enc, $out] = cipherFiles();
    file_put_contents($plain, random_bytes(2 * 1024 * 1024 + 123)); // 3 chunks
    $cipher = new BackupCipher(random_bytes(32));

    $cipher->encryptFile($plain, $enc);
    $cipher->decryptFile($enc, $out);

    expect(file_get_contents($enc))->not->toContain(substr(file_get_contents($plain), 0, 64))
        ->and(hash_file('sha256', $out))->toBe(hash_file('sha256', $plain));
});

it('rejects the wrong key, an edited file and a cut-off file', function () {
    [$plain, $enc, $out] = cipherFiles();
    file_put_contents($plain, str_repeat('shop data ', 200000));
    $key = random_bytes(32);
    (new BackupCipher($key))->encryptFile($plain, $enc);

    expect(fn () => (new BackupCipher(random_bytes(32)))->decryptFile($enc, $out))->toThrow(RuntimeException::class, 'wrong key');

    $bytes = file_get_contents($enc);
    file_put_contents($enc.'.edit', substr_replace($bytes, chr(ord($bytes[100]) ^ 1), 100, 1));
    expect(fn () => (new BackupCipher($key))->decryptFile($enc.'.edit', $out))->toThrow(RuntimeException::class);

    file_put_contents($enc.'.cut', substr($bytes, 0, (int) (strlen($bytes) * 0.6)));
    expect(fn () => (new BackupCipher($key))->decryptFile($enc.'.cut', $out))->toThrow(RuntimeException::class)
        ->and(file_exists($out))->toBeFalse();
});

it('refuses a key that is not 32 bytes and an unset key', function () {
    expect(fn () => new BackupCipher('short'))->toThrow(RuntimeException::class);
    config(['shopstock.backup.key' => null]);
    expect(fn () => BackupCipher::fromConfig())->toThrow(RuntimeException::class, 'BACKUP_KEY is not set');
});
