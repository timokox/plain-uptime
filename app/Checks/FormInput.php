<?php

declare(strict_types=1);

namespace App\Checks;

use SensitiveParameter;

/** Reads and judges single values of the form for monitors. */
final class FormInput
{
    private const int MAX_LENGTH = 1000;

    /** @param array<string, mixed> $post */
    public static function text(#[SensitiveParameter] array $post, string $field): string
    {
        return is_string($post[$field] ?? null) ? $post[$field] : '';
    }

    /**
     * @param array<string, mixed> $post
     * @param callable(string): string $clean
     * @return list<string> always $count entries
     */
    public static function rows(#[SensitiveParameter] array $post, string $field, int $count, callable $clean): array
    {
        $values = is_array($post[$field] ?? null) ? $post[$field] : [];

        return array_map(
            static fn (int $row): string => $clean(self::text($values, (string) $row)),
            range(0, $count - 1),
        );
    }

    /** Line breaks would add headers to a request. */
    public static function isPlainText(#[SensitiveParameter] string $value): bool
    {
        return strlen($value) <= self::MAX_LENGTH
            && mb_check_encoding($value, 'UTF-8')
            && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1;
    }

    /** @param list<int> $allowed */
    public static function isNumberIn(string $value, array $allowed): bool
    {
        return in_array($value, array_map(strval(...), $allowed), true);
    }
}
