<?php

declare(strict_types=1);

namespace App\Install;

/** Validation of the installer form. */
final class InstallForm
{
    public const array LANGUAGES = ['de', 'en'];

    private const int PASSWORD_MIN_CHARACTERS = 12;
    /** bcrypt ignores everything after 72 bytes. */
    private const int PASSWORD_MAX_BYTES = 72;
    private const int EMAIL_MAX_LENGTH = 254;

    /**
     * @param array<string, mixed> $post
     * @return array{values: array<string, string>, errors: array<string, string>}
     *         errors: field => translation key
     */
    public static function validate(array $post): array
    {
        $text = static fn (string $field): string => is_string($post[$field] ?? null) ? $post[$field] : '';
        $values = [
            'username' => trim($text('username')),
            'email' => trim($text('email')),
            'password' => $text('password'),
            'password_repeat' => $text('password_repeat'),
            'language' => $text('language'),
        ];

        return ['values' => $values, 'errors' => array_filter([
            'username' => self::usernameError($values['username']),
            'email' => self::emailError($values['email']),
            'password' => self::passwordError($values['password']),
            'password_repeat' => $values['password'] === $values['password_repeat'] ? null : 'install.error.password_repeat',
            'language' => in_array($values['language'], self::LANGUAGES, true) ? null : 'install.error.language',
        ])];
    }

    /** The explicit choice wins, then the browser setting, then English. */
    public static function language(mixed $choice, string $acceptLanguage): string
    {
        if (in_array($choice, self::LANGUAGES, true)) {
            return $choice;
        }

        $best = 'en';
        $bestQuality = 0.0;
        foreach (explode(',', strtolower($acceptLanguage)) as $entry) {
            // For example "de-AT;q=0.8"
            [$tag, $quality] = [...explode(';q=', str_replace(' ', '', $entry), 2), '1'];
            $language = explode('-', $tag)[0];
            if (in_array($language, self::LANGUAGES, true) && (float) $quality > $bestQuality) {
                $best = $language;
                $bestQuality = (float) $quality;
            }
        }

        return $best;
    }

    private static function usernameError(string $username): ?string
    {
        return match (true) {
            $username === '' => 'install.error.required',
            preg_match('/\A[A-Za-z0-9._@-]{3,64}\z/', $username) !== 1 => 'install.error.username',
            default => null,
        };
    }

    private static function emailError(string $email): ?string
    {
        return match (true) {
            $email === '' => 'install.error.required',
            strlen($email) > self::EMAIL_MAX_LENGTH,
            filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'install.error.email',
            default => null,
        };
    }

    private static function passwordError(string $password): ?string
    {
        return match (true) {
            $password === '' => 'install.error.required',
            // bcrypt cannot handle null bytes.
            !mb_check_encoding($password, 'UTF-8'), str_contains($password, "\0") => 'install.error.password_characters',
            mb_strlen($password, 'UTF-8') < self::PASSWORD_MIN_CHARACTERS => 'install.error.password_short',
            strlen($password) > self::PASSWORD_MAX_BYTES => 'install.error.password_long',
            default => null,
        };
    }
}
