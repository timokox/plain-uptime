<?php

declare(strict_types=1);

namespace App\Checks;

use ValueError;

/** A text that has to be part of an answer, or must not be. */
final readonly class Keyword
{
    /** Only this much of an answer is read and searched. */
    public const int MAX_BYTES = 1_048_576;

    /** For pages that are not UTF-8 and do not name their encoding. */
    private const string FALLBACK_CHARSET = 'Windows-1252';
    /** Where browsers look for the encoding in the page itself. */
    private const int CHARSET_BYTES = 1024;

    public function __construct(
        public string $text,
        /** false: the text must not occur */
        public bool $isWanted = true,
        public bool $isCaseSensitive = false,
    ) {}

    public function isFulfilledBy(string $body, ?string $contentType): bool
    {
        $body = self::toUtf8($body, $contentType);
        $isFound = $this->isCaseSensitive
            ? str_contains($body, $this->text)
            : str_contains(mb_strtolower($body), mb_strtolower($this->text));

        return $isFound === $this->isWanted;
    }

    private static function toUtf8(string $body, ?string $contentType): string
    {
        $pattern = '/charset\s*=\s*["\']?([a-z0-9_:.-]+)/i';
        $isNamed = preg_match($pattern, (string) $contentType, $match) === 1
            || preg_match($pattern, substr($body, 0, self::CHARSET_BYTES), $match) === 1;
        // The limit may have cut the last character in half.
        $whole = strlen($body) < self::MAX_BYTES ? $body : preg_replace('/[\xc0-\xff][\x80-\xbf]*\z/', '', $body);
        $isUtf8 = mb_check_encoding((string) $whole, 'UTF-8');
        $charset = $isNamed ? $match[1] : ($isUtf8 ? 'UTF-8' : self::FALLBACK_CHARSET);
        try {
            return mb_convert_encoding($body, 'UTF-8', $charset);
        } catch (ValueError) {
            // An encoding that PHP does not know.
            return mb_scrub($body, 'UTF-8');
        }
    }
}
