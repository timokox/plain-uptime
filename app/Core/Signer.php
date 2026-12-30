<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use SensitiveParameter;

/** Keyed hashes with the app_key. The purpose keeps a value made for one use from being valid for another. */
final readonly class Signer
{
    public function __construct(#[SensitiveParameter] private string $key)
    {
        if (strlen($key) < 32) {
            throw new RuntimeException('app_key in config/config.php is missing or too short.');
        }
    }

    public function sign(string $purpose, string $data): string
    {
        return hash_hmac('sha256', $purpose . "\0" . $data, $this->key);
    }
}
