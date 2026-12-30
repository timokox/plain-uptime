<?php

declare(strict_types=1);

namespace App\Notify;

use RuntimeException;
use SensitiveParameter;

/** A message could not be sent. $error is a key below notify.error in the language files. */
final class ChannelException extends RuntimeException
{
    private const int MAX_DETAIL_LENGTH = 500;

    public function __construct(
        public readonly string $error,
        public readonly ?string $detail = null,
        /** Some recipients have the message already, so it must not be sent again. */
        public readonly bool $isPartlySent = false,
    ) {
        parent::__construct($error);
    }

    /**
     * Removes credentials from what the other side answered, and shortens it.
     *
     * @param list<string> $secrets
     */
    public function withoutSecrets(#[SensitiveParameter] array $secrets): self
    {
        if ($this->detail === null) {
            return $this;
        }
        // Also the parts, because of values such as "Authorization: Bearer abc".
        $words = array_merge(...array_map(static fn (string $secret): array => explode(' ', $secret), $secrets));
        $hidden = array_filter([...$secrets, ...$words], static fn (string $value): bool => strlen($value) >= 6);
        $detail = str_replace($hidden, '***', mb_scrub($this->detail, 'UTF-8'));
        $detail = (string) preg_replace('~(https?://[^/\s"\'<>]+)[^\s"\'<>]*~i', '$1/…', $detail);
        $detail = trim((string) preg_replace('/[\x00-\x20\x7f]+/', ' ', $detail));

        return new self($this->error, mb_substr($detail, 0, self::MAX_DETAIL_LENGTH), $this->isPartlySent);
    }
}
