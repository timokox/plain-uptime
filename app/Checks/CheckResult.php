<?php

declare(strict_types=1);

namespace App\Checks;

final readonly class CheckResult
{
    public function __construct(
        public bool $isOk,
        public ?int $responseMs = null,
        public ?int $statusCode = null,
        /** Short key such as "timeout", see check.error in the language files. */
        public ?string $error = null,
        /** Technical text for administrators, never for public pages. */
        public ?string $detail = null,
        public ?int $connectMs = null,
        public ?int $tlsMs = null,
        /** End of the certificate, null when the check does not look at one. */
        public ?int $expiresAt = null,
    ) {}
}
