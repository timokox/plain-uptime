<?php

declare(strict_types=1);

namespace App\Core;

/** What a new password has to look like, wherever one can be set. */
final class PasswordRules
{
    private const int MIN_CHARACTERS = 12;
    /** bcrypt ignores everything after 72 bytes. */
    private const int MAX_BYTES = 72;

    /** @return array<string, string> field => translation key, empty when both fields are fine */
    public static function errors(string $password, string $repeated): array
    {
        return array_filter([
            'password' => self::error($password),
            'password_repeat' => $password === $repeated ? null : 'form.error.password_repeat',
        ]);
    }

    /** @return string|null translation key, null when the password is fine */
    public static function error(string $password, int $minCharacters = self::MIN_CHARACTERS): ?string
    {
        return match (true) {
            $password === '' => 'form.error.required',
            // bcrypt cannot handle null bytes.
            !mb_check_encoding($password, 'UTF-8'), str_contains($password, "\0") => 'form.error.password_characters',
            mb_strlen($password, 'UTF-8') < $minCharacters => 'form.error.password_short',
            strlen($password) > self::MAX_BYTES => 'form.error.password_long',
            default => null,
        };
    }
}
