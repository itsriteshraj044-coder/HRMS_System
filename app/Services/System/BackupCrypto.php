<?php

namespace App\Services\System;

use RuntimeException;

/**
 * Backup archive encryption with libsodium secretstream
 * (XChaCha20-Poly1305, authenticated, chunked so large archives stream in
 * constant memory). Format: "HRMSENC1" | 24-byte stream header | chunks.
 *
 * The key is HRMS_BACKUP_KEY (base64, 32 bytes) — deliberately separate
 * from APP_KEY so it can be kept off the server with the backups' copies.
 * Generate one with `php artisan hrms:backup-key`.
 */
final class BackupCrypto
{
    public const MAGIC = 'HRMSENC1';

    private const CHUNK = 65536;

    public static function key(): ?string
    {
        $raw = (string) config('hrms.backups.encryption_key', '');
        if ($raw === '') {
            return null;
        }
        $key = base64_decode(str_starts_with($raw, 'base64:') ? substr($raw, 7) : $raw, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('HRMS_BACKUP_KEY must be 32 bytes, base64-encoded (use `php artisan hrms:backup-key`).');
        }

        return $key;
    }

    public static function enabled(): bool
    {
        return function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push') && self::key() !== null;
    }

    public static function generateKey(): string
    {
        return 'base64:'.base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    public static function encryptFile(string $source, string $target, ?string $key = null): void
    {
        $key ??= self::key() ?? throw new RuntimeException('No backup encryption key configured.');
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('Cannot open backup files for encryption.');
        }
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($out, self::MAGIC.$header);
        $size = filesize($source);
        $read = 0;
        do {
            $chunk = fread($in, self::CHUNK);
            $read += strlen((string) $chunk);
            $tag = $read >= $size ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, (string) $chunk, '', $tag));
        } while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
        fclose($in);
        fclose($out);
        sodium_memzero($state);
    }

    public static function decryptFile(string $source, string $target, ?string $key = null): void
    {
        $key ??= self::key() ?? throw new RuntimeException('No backup encryption key configured.');
        $in = fopen($source, 'rb');
        if (! $in || fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new RuntimeException('Not an encrypted HRMS backup.');
        }
        $header = fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
        $out = fopen($target, 'wb');
        $final = false;
        while (! feof($in)) {
            $chunk = fread($in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
            if ($chunk === '' || $chunk === false) {
                break;
            }
            $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
            if ($res === false) {
                fclose($out);
                @unlink($target);
                throw new RuntimeException('Backup decryption failed: wrong key or the file was modified.');
            }
            [$plain, $tag] = $res;
            fwrite($out, $plain);
            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                $final = true;
                break;
            }
        }
        fclose($in);
        fclose($out);
        if (! $final) {
            @unlink($target);
            throw new RuntimeException('Backup decryption failed: the file is truncated.');
        }
    }

    public static function isEncrypted(string $path): bool
    {
        $h = @fopen($path, 'rb');
        $magic = $h ? fread($h, strlen(self::MAGIC)) : '';
        $h && fclose($h);

        return $magic === self::MAGIC;
    }
}
