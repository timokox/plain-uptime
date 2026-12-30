<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Ends a request with an HTTP error status; the front controller renders the page. */
final class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $headers
     * @param string|null $textKey translation key with "title" and "text", by default the one of the status
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers = [],
        string $message = '',
        public readonly ?string $textKey = null,
    ) {
        parent::__construct($message !== '' ? $message : "HTTP {$status}", $status);
    }
}
