<?php

declare(strict_types=1);

namespace App\Checks;

use SensitiveParameter;

/** Validation of the form for monitors: the fields that all types share, and those of one type. */
final readonly class MonitorForm
{
    public const array INTERVALS = [60, 120, 300, 600, 900, 1800, 3600, 21600, 43200, 86400];
    /** 0: no reminders during a lasting outage. */
    public const array REMINDERS = [0, 900, 1800, 3600, 10800, 21600, 43200, 86400];
    /** A check started by a web request has to finish within the time limit of the host. */
    public const int MAX_TIMEOUT = 20;
    public const int MAX_CONFIRMATIONS = 10;

    private const int MAX_NAME_LENGTH = 100;

    public function __construct(private MonitorType $type)
    {
    }

    /** @return array<string, mixed> input of an empty form */
    public function defaults(): array
    {
        return [
            'name' => '',
            'group' => '',
            'interval' => '300',
            'timeout' => '10',
            'confirm_failures' => '2',
            'reminder' => '0',
            ...$this->type->defaults(),
        ];
    }

    /**
     * @param array<string, mixed> $monitor
     * @return array<string, mixed> input of the form for an existing monitor, without any secret
     */
    public function fromMonitor(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        return [
            'name' => $monitor['name'],
            'group' => $monitor['group_name'],
            'interval' => (string) $monitor['interval_seconds'],
            'timeout' => (string) $monitor['timeout_seconds'],
            'confirm_failures' => (string) $monitor['confirm_failures'],
            'reminder' => (string) ($monitor['reminder_seconds'] ?? 0),
            ...$this->type->toInput($monitor, $stored),
        ];
    }

    /**
     * @param array<string, mixed> $post
     * @param Credentials $stored of the monitor before the change
     * @param string|null $storedTarget target of the monitor before the change
     * @return array{input: array<string, mixed>, errors: array<string, string>, values: array<string, mixed>,
     *         credentials: Credentials} input: for showing the form again, without secrets;
     *         errors: field => translation key; values: for MonitorRepo, only usable without errors
     */
    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored = new Credentials(),
        ?string $storedTarget = null,
    ): array {
        $own = $this->type->validate($post, $stored, $storedTarget);
        $name = trim(FormInput::text($post, 'name'));
        $fixedTimeout = $this->type->fixedTimeout();
        // A call that is missing stays missing, so there is nothing to confirm.
        $confirmations = $this->type->isPassive() ? '1' : trim(FormInput::text($post, 'confirm_failures'));
        $input = [
            // What is checked is enough to start.
            'name' => $name === '' ? mb_substr($own->suggestedName, 0, self::MAX_NAME_LENGTH) : $name,
            'group' => trim(FormInput::text($post, 'group')),
            'interval' => FormInput::text($post, 'interval'),
            'timeout' => $fixedTimeout === null ? trim(FormInput::text($post, 'timeout')) : (string) $fixedTimeout,
            'confirm_failures' => $confirmations,
            'reminder' => FormInput::text($post, 'reminder'),
            ...$own->input,
        ];
        $choice = static fn (string $field, array $allowed, string $error = 'choice'): ?string =>
            FormInput::isNumberIn($input[$field], $allowed) ? null : "monitors.error.{$error}";

        return [
            'input' => $input,
            'errors' => array_filter([
                ...$own->errors,
                'name' => $own->errors['name'] ?? self::nameError($input['name']),
                'group' => self::nameError($input['group']),
                'interval' => $choice('interval', self::INTERVALS),
                'timeout' => $choice('timeout', range(1, self::MAX_TIMEOUT), 'timeout'),
                'confirm_failures' => $choice('confirm_failures', range(1, self::MAX_CONFIRMATIONS), 'confirm_failures'),
                'reminder' => $choice('reminder', self::REMINDERS),
            ]),
            'values' => [
                'name' => $input['name'],
                'group_name' => $input['group'],
                'target' => $own->target,
                'interval_seconds' => (int) $input['interval'],
                'timeout_seconds' => (int) $input['timeout'],
                'confirm_failures' => (int) $input['confirm_failures'],
                'reminder_seconds' => (int) $input['reminder'] ?: null,
                'settings' => $own->settings,
            ],
            'credentials' => $own->credentials,
        ];
    }

    private static function nameError(string $name): ?string
    {
        return FormInput::isPlainText($name) && mb_strlen($name) <= self::MAX_NAME_LENGTH ? null : 'monitors.error.name';
    }
}
