<?php

declare(strict_types=1);

namespace App\Notify;

use App\Install\InstallForm;
use DateTimeZone;
use SensitiveParameter;

/** Validation of the form for a channel. The fields for its settings come from the channel. */
final class ChannelForm
{
    private const int MAX_NAME_LENGTH = 100;
    private const int MAX_VALUE_LENGTH = 2048;

    /**
     * Empty secrets keep what is stored, as long as the messages go to the same place. See MonitorForm::validate().
     *
     * @param array<string, mixed> $post
     * @param array<string, string>|null $stored settings before the change, null for a new channel
     * @return array{input: array<string, mixed>, errors: array<string, string>, settings: array<string, string>}
     *         input: for showing the form again, without secrets
     */
    public static function validate(
        Channel $channel,
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] ?array $stored = null,
    ): array {
        $text = static fn (string $field): string => is_string($post[$field] ?? null) ? trim($post[$field]) : '';
        $input = [
            'name' => $text('name'),
            'locale' => $text('locale'),
            'timezone' => $text('timezone'),
            'is_enabled' => $text('is_enabled') === '1',
            'is_default' => $text('is_default') === '1',
            'monitors' => self::ids($post['monitors'] ?? null),
        ];
        $errors = array_filter([
            'name' => match (true) {
                $input['name'] === '' => 'form.error.required',
                mb_strlen($input['name']) > self::MAX_NAME_LENGTH, !self::isPlainText($input['name']) => 'monitors.error.name',
                default => null,
            },
            'locale' => in_array($input['locale'], InstallForm::LANGUAGES, true) ? null : 'form.error.language',
            'timezone' => in_array($input['timezone'], DateTimeZone::listIdentifiers(), true) ? null : 'form.error.timezone',
        ]);

        $settings = [];
        $kept = [];
        foreach ($channel->fields() as $field) {
            $value = $text($field->name);
            $isKept = $value === '' && $field->isSecret && ($stored[$field->name] ?? '') !== ''
                && ($field->isRequired || $text("is_{$field->name}_removed") !== '1');
            if ($isKept) {
                $kept[] = $field->name;
                $value = $stored[$field->name];
            }
            $settings[$field->name] = $value;
            if (!$field->isSecret) {
                $input[$field->name] = $value;
            }
            if ($value === '' && $field->isRequired) {
                $errors[$field->name] = 'form.error.required';
            } elseif (!self::isPlainText($value) || strlen($value) > self::MAX_VALUE_LENGTH) {
                $errors[$field->name] = 'monitors.error.characters';
            }
        }
        if (array_intersect_key($errors, $settings) === []) {
            $errors += $channel->validate($settings);
        }
        if ($kept !== [] && $stored !== null && !$channel->isSameDestination($stored, $settings)) {
            $errors += array_fill_keys($kept, 'channels.error.enter_again');
        }

        return ['input' => $input, 'errors' => $errors, 'settings' => $settings];
    }

    /** @return list<int> numbers from checkboxes such as name="monitors[]" */
    public static function ids(mixed $values): array
    {
        $isId = static fn (mixed $value): bool => is_string($value) && preg_match('/\A[1-9][0-9]{0,17}\z/', $value) === 1;

        return array_values(array_unique(array_map(intval(...), array_filter(is_array($values) ? $values : [], $isId))));
    }

    private static function isPlainText(#[SensitiveParameter] string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8') && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1;
    }
}
