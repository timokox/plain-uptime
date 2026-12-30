<?php

declare(strict_types=1);

namespace App\Checks;

/** A list of HTTP status codes and ranges, such as "200-299, 401". */
final class StatusCodes
{
    public const string DEFAULT = '200-399';

    private const int MAX_LENGTH = 200;

    /** @return string|null uniform notation, null when the list is not valid */
    public static function normalise(string $list): ?string
    {
        if (strlen($list) > self::MAX_LENGTH) {
            return null;
        }

        $entries = [];
        foreach (explode(',', $list) as $entry) {
            if (preg_match('/\A\s*([2-5][0-9]{2})(?:\s*-\s*([2-5][0-9]{2}))?\s*\z/', $entry, $matches) !== 1) {
                return null;
            }
            $end = $matches[2] ?? null;
            if ($end !== null && $end < $matches[1]) {
                return null;
            }
            $entries[] = $matches[1] . ($end === null ? '' : "-{$end}");
        }

        return implode(', ', $entries);
    }

    /** @param string $list see normalise() */
    public static function contains(string $list, int $code): bool
    {
        return array_any(explode(', ', $list), static function (string $entry) use ($code): bool {
            $range = explode('-', $entry);

            return $code >= (int) $range[0] && $code <= (int) ($range[1] ?? $range[0]);
        });
    }
}
