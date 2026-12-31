<?php

declare(strict_types=1);

namespace App\Status;

use App\Checks\FormInput;
use App\Core\PasswordRules;
use App\Install\InstallForm;
use DateTimeZone;
use SensitiveParameter;

/** Validation of the form for a status page. */
final class StatusPageForm
{
    private const int MAX_NAME_LENGTH = 100;
    /** Fewer than for an account: many people share it, and it only opens one page. */
    private const int MIN_PASSWORD_LENGTH = 8;

    /**
     * @param array<string, mixed> $post
     * @param list<int> $monitorIds all monitors there are; others are ignored
     * @return array{input: array<string, mixed>, errors: array<string, string>, names: array<int, string>, password: string}
     *         input: for showing the form again, without the password; errors: field => translation key, "monitor_5" for the public name of monitor 5;
     *         names: monitor ID => public name in the chosen order
     */
    public static function validate(#[SensitiveParameter] array $post, array $monitorIds): array
    {
        $text = static fn (string $field): string => trim(FormInput::text($post, $field));
        $rows = self::rows($post['monitors'] ?? null, $monitorIds);
        $shown = array_filter($rows, static fn (array $row): bool => $row['is_shown']);
        $password = FormInput::text($post, 'password');
        $accent = $text('accent');
        $input = [
            'title' => $text('title'),
            'slug' => $text('slug'),
            'locale' => $text('locale'),
            'timezone' => $text('timezone'),
            'is_indexed' => $text('is_indexed') === '1',
            'accent' => Accent::parse($accent) ?? $accent,
            'is_password_removed' => $text('is_password_removed') === '1',
            'is_logo_removed' => $text('is_logo_removed') === '1',
            'monitors' => $rows,
        ];

        $errors = array_filter([
            'title' => self::nameError($input['title'], 'form.error.required'),
            'slug' => preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?\z/', $input['slug']) === 1 ? null : 'status_pages.error.slug',
            'locale' => in_array($input['locale'], InstallForm::LANGUAGES, true) ? null : 'form.error.language',
            'timezone' => in_array($input['timezone'], DateTimeZone::listIdentifiers(), true) ? null : 'form.error.timezone',
            'accent' => $accent === '' || Accent::parse($accent) !== null ? null : 'status_pages.error.accent',
            'password' => $password === '' ? null : self::passwordError($password),
            'monitors' => $shown === [] ? 'status_pages.error.monitors' : null,
        ]);
        foreach ($shown as $id => $row) {
            $error = self::nameError($row['name'], 'status_pages.error.public_name');
            if ($error !== null) {
                $errors["monitor_{$id}"] = $error;
            }
        }

        // Stable: monitors with the same number stay in the order of the form, those without one come last.
        uasort($shown, static fn (array $a, array $b): int => self::order($a) <=> self::order($b));

        return [
            'input' => $input,
            'errors' => $errors,
            'names' => array_map(static fn (array $row): string => $row['name'], $shown),
            'password' => $password,
        ];
    }

    /**
     * @param list<int> $monitorIds
     * @return array<int, array{is_shown: bool, name: string, position: string}>
     */
    private static function rows(mixed $values, array $monitorIds): array
    {
        $rows = [];
        foreach ($monitorIds as $id) {
            $row = is_array($values) && is_array($values[$id] ?? null) ? $values[$id] : [];
            $rows[$id] = [
                'is_shown' => FormInput::text($row, 'is_shown') === '1',
                'name' => trim(FormInput::text($row, 'name')),
                'position' => trim(FormInput::text($row, 'position')),
            ];
        }

        return $rows;
    }

    /** @param array{position: string} $row */
    private static function order(array $row): int
    {
        return preg_match('/\A[0-9]{1,6}\z/', $row['position']) === 1 ? (int) $row['position'] : PHP_INT_MAX;
    }

    private static function passwordError(#[SensitiveParameter] string $password): ?string
    {
        $error = PasswordRules::error($password, self::MIN_PASSWORD_LENGTH);

        return $error === 'form.error.password_short' ? 'status_pages.error.password_short' : $error;
    }

    private static function nameError(string $name, string $missing): ?string
    {
        return match (true) {
            $name === '' => $missing,
            mb_strlen($name) > self::MAX_NAME_LENGTH, !FormInput::isPlainText($name) => 'monitors.error.name',
            default => null,
        };
    }
}
