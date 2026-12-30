<?php

declare(strict_types=1);

namespace App\Notify;

/** Body of the requests that channels send. */
final class Json
{
    public const string HEADER = 'Content-Type: application/json';

    /** @param array<string, mixed> $values */
    public static function encode(array $values): string
    {
        return json_encode(
            $values,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
