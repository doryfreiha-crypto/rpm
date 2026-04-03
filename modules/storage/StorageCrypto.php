<?php
/**
 * StorageCrypto
 *
 * AES-256-GCM authenticated encryption for files stored on disk.
 * (HIPAA §164.312(a)(2)(iv) — encryption at rest; GDPR Art.32)
 *
 * Binary format of an encrypted file:
 *   Bytes  0– 3  : Magic header  "RPM\x01"
 *   Bytes  4–15  : IV / nonce    (12 bytes, random per file)
 *   Bytes 16–31  : Auth tag      (16 bytes, GCM authentication tag)
 *   Bytes 32–end : Ciphertext    (same length as plaintext)
 *
 * Key management (checked in order):
 *   1. Environment variable FILE_ENC_KEY (64-char hex = 32 bytes) — preferred in production
 *   2. storage/.keyfile (binary 32 bytes) — auto-generated in development
 *
 * IMPORTANT: Back up your key. Losing it makes all encrypted files permanently unreadable.
 */
class StorageCrypto
{
    const MAGIC   = "\x52\x50\x4D\x01";  // "RPM\x01"
    const IV_LEN  = 12;
    const TAG_LEN = 16;
    const KEY_LEN = 32;
    const CIPHER  = 'aes-256-gcm';

    // Header size = MAGIC(4) + IV(12) + TAG(16)
    const HEADER_LEN = 32;

    private static ?string $key = null;

    // ── Key loading ───────────────────────────────────────────────────────

    public static function key(): string
    {
        if (self::$key !== null) return self::$key;

        // 1. Env var (production — never stored on disk)
        $hex = getenv('FILE_ENC_KEY') ?: (defined('FILE_ENC_KEY') ? FILE_ENC_KEY : '');
        if ($hex && strlen($hex) === 64 && ctype_xdigit($hex)) {
            return self::$key = hex2bin($hex);
        }

        // 2. Key file (development fallback)
        $keyFile = __DIR__ . '/../../storage/.keyfile';
        if (file_exists($keyFile)) {
            $raw = file_get_contents($keyFile);
            if (strlen($raw) === self::KEY_LEN) {
                return self::$key = $raw;
            }
        }

        // 3. Auto-generate and persist (first run in development)
        $raw = random_bytes(self::KEY_LEN);
        $dir = dirname($keyFile);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        file_put_contents($keyFile, $raw, LOCK_EX);
        chmod($keyFile, 0600);

        error_log(
            'StorageCrypto: New 256-bit encryption key generated at ' . realpath($keyFile) . '. ' .
            'CRITICAL: Back this file up securely. Losing it renders all encrypted files unreadable. ' .
            'In production, set the FILE_ENC_KEY environment variable instead.'
        );

        return self::$key = $raw;
    }

    /**
     * Return the hex-encoded key (for displaying to admin for backup purposes).
     */
    public static function keyHex(): string
    {
        return bin2hex(self::key());
    }

    // ── Encrypt / Decrypt ─────────────────────────────────────────────────

    /**
     * Encrypt arbitrary bytes.
     *
     * @throws RuntimeException on OpenSSL failure
     */
    public static function encrypt(string $plaintext): string
    {
        $key = self::key();
        $iv  = random_bytes(self::IV_LEN);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',        // additional authenticated data (none)
            self::TAG_LEN
        );

        if ($ciphertext === false) {
            throw new RuntimeException('StorageCrypto::encrypt failed: ' . openssl_error_string());
        }

        return self::MAGIC . $iv . $tag . $ciphertext;
    }

    /**
     * Decrypt a file produced by encrypt().
     *
     * Returns false if the data does not carry the magic header
     * (i.e. it is an unencrypted legacy file — caller should use it as-is).
     *
     * @throws RuntimeException if the file is encrypted but decryption fails
     *                          (wrong key, truncated file, or tampered ciphertext)
     */
    public static function decrypt(string $data): string|false
    {
        if (!self::isEncrypted($data)) {
            return false;   // plaintext legacy file
        }

        $iv  = substr($data, 4,  self::IV_LEN);
        $tag = substr($data, 16, self::TAG_LEN);
        $ct  = substr($data, self::HEADER_LEN);

        $plaintext = openssl_decrypt(
            $ct,
            self::CIPHER,
            self::key(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new RuntimeException(
                'StorageCrypto::decrypt failed — wrong key, truncated file, or tampered data. '
                . openssl_error_string()
            );
        }

        return $plaintext;
    }

    // ── File helpers ──────────────────────────────────────────────────────

    /**
     * Encrypt a file in-place (reads, encrypts, writes back).
     * Returns false if the file is already encrypted (no-op).
     */
    public static function encryptFile(string $path): bool
    {
        $data = file_get_contents($path);
        if ($data === false) throw new RuntimeException("Cannot read: $path");
        if (self::isEncrypted($data)) return false;  // already encrypted

        $enc = self::encrypt($data);
        file_put_contents($path, $enc, LOCK_EX);
        return true;
    }

    /**
     * Read a file from disk and return the plaintext regardless of whether
     * it is encrypted or not. Suitable for serving files to the browser.
     *
     * @throws RuntimeException on decryption failure
     */
    public static function readPlaintext(string $path): string
    {
        $data = file_get_contents($path);
        if ($data === false) throw new RuntimeException("Cannot read: $path");

        $plain = self::decrypt($data);
        return $plain === false ? $data : $plain;  // legacy file → return as-is
    }

    /**
     * Write plaintext to disk as an encrypted file.
     * Replaces the file if it already exists.
     */
    public static function writePlaintext(string $path, string $plaintext): void
    {
        file_put_contents($path, self::encrypt($plaintext), LOCK_EX);
    }

    // ── Detection ─────────────────────────────────────────────────────────

    public static function isEncrypted(string $data): bool
    {
        return str_starts_with($data, self::MAGIC);
    }

    public static function isFileEncrypted(string $path): bool
    {
        $handle = fopen($path, 'rb');
        if (!$handle) return false;
        $header = fread($handle, 4);
        fclose($handle);
        return $header === self::MAGIC;
    }
}
