<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use SensitiveParameter;

/** Encrypts credentials for the database with AES-256-GCM. Stored as Base64 of nonce, tag and ciphertext. */
final readonly class Crypto
{
    private const string CIPHER = 'aes-256-gcm';
    private const int NONCE_BYTES = 12;
    private const int TAG_BYTES = 16;

    private string $key;

    public function __construct(#[SensitiveParameter] string $appKey)
    {
        if (strlen($appKey) < 32) {
            throw new RuntimeException('app_key in config/config.php is missing or too short.');
        }
        // Signer uses app_key as well. A derived key keeps the two uses apart.
        $this->key = hash_hkdf('sha256', $appKey, 32, 'encryption');
    }

    /** @param string $purpose has to be the same when decrypting, so that values cannot be swapped between uses */
    public function encrypt(#[SensitiveParameter] string $plain, string $purpose): string
    {
        $nonce = random_bytes(self::NONCE_BYTES);
        $encrypted = openssl_encrypt(
            $plain,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $purpose,
            self::TAG_BYTES,
        );
        if ($encrypted === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return base64_encode($nonce . $tag . $encrypted);
    }

    /** @return string|null null when the value was changed or encrypted with another app_key */
    public function decrypt(string $value, string $purpose): ?string
    {
        $bytes = base64_decode($value, true);
        if ($bytes === false || strlen($bytes) < self::NONCE_BYTES + self::TAG_BYTES) {
            return null;
        }

        $plain = openssl_decrypt(
            substr($bytes, self::NONCE_BYTES + self::TAG_BYTES),
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            substr($bytes, 0, self::NONCE_BYTES),
            substr($bytes, self::NONCE_BYTES, self::TAG_BYTES),
            $purpose,
        );

        return $plain === false ? null : $plain;
    }
}
