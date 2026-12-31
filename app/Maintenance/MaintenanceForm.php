<?php

declare(strict_types=1);

namespace App\Maintenance;

use App\Checks\FormInput;
use App\Notify\ChannelForm;
use DateTimeImmutable;
use DateTimeZone;

/** Validation of the form for a maintenance window. */
final class MaintenanceForm
{
    /** As sent by <input type="datetime-local">. */
    private const string DATE_TIME = 'Y-m-d\TH:i';
    private const int MAX_NAME_LENGTH = 100;
    private const int DEFAULT_DURATION_MINUTES = 60;
    /** A wrong year would otherwise silence all alarms for good. */
    private const int MAX_SINGLE_SECONDS = 30 * 86_400;

    /** @return array<string, mixed> input for a new window: the next full hour */
    public static function defaults(string $timezone, int $now): array
    {
        $start = $now - $now % 3600 + 3600;

        return self::texts([
            'name' => '',
            'repetition' => Schedule::ONCE,
            'timezone' => $timezone,
            'starts_at' => $start,
            'ends_at' => $start + 3600,
            'weekdays' => [],
            'monitors' => [],
            'groups' => [],
            'is_announced' => 1,
        ]);
    }

    /**
     * @param array<string, mixed> $window see MaintenanceRepo::find()
     * @return array<string, mixed>
     */
    public static function fromWindow(array $window): array
    {
        return self::texts($window);
    }

    /**
     * @param array<string, mixed> $post
     * @param list<int> $monitorIds all monitors there are; others are ignored
     * @param list<string> $groups all groups to choose from; others are ignored
     * @return array{input: array<string, mixed>, errors: array<string, string>, values: array<string, mixed>}
     *         values: for MaintenanceRepo, only without errors
     */
    public static function validate(array $post, array $monitorIds, array $groups, int $now): array
    {
        $text = static fn (string $field): string => trim(FormInput::text($post, $field));
        $weekdays = ChannelForm::ids($post['weekdays'] ?? null);
        $chosenGroups = is_array($post['groups'] ?? null) ? $post['groups'] : [];
        $input = [
            'name' => $text('name'),
            'repetition' => $text('repetition'),
            'timezone' => $text('timezone'),
            'starts_at' => $text('starts_at'),
            'ends_at' => $text('ends_at'),
            'start_time' => $text('start_time'),
            'duration_minutes' => $text('duration_minutes'),
            'weekdays' => array_values(array_intersect(range(1, 7), $weekdays)),
            'month_day' => $text('month_day'),
            'monitors' => array_values(array_intersect($monitorIds, ChannelForm::ids($post['monitors'] ?? null))),
            'groups' => array_values(array_filter($groups, static fn (string $group): bool => in_array($group, $chosenGroups, true))),
            'is_announced' => (int) (($post['is_announced'] ?? null) === '1'),
        ];
        $isKnownZone = in_array($input['timezone'], DateTimeZone::listIdentifiers(), true);
        $zone = Schedule::zone($input['timezone']);
        $isOnce = $input['repetition'] === Schedule::ONCE;

        $errors = array_filter([
            'name' => match (true) {
                $input['name'] === '' => 'form.error.required',
                mb_strlen($input['name']) > self::MAX_NAME_LENGTH, !FormInput::isPlainText($input['name']) => 'monitors.error.name',
                default => null,
            },
            'repetition' => in_array($input['repetition'], Schedule::REPETITIONS, true) ? null : 'maintenance.error.repetition',
            ...($isOnce ? self::singleErrors($input, $zone, $now) : self::repeatedErrors($input)),
            'timezone' => $isKnownZone ? null : 'form.error.timezone',
            'monitors' => $input['monitors'] === [] && $input['groups'] === [] ? 'maintenance.error.monitors' : null,
        ]);

        return ['input' => $input, 'errors' => $errors, 'values' => $errors === [] ? self::values($input, $zone) : []];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, ?string>
     */
    private static function singleErrors(array $input, DateTimeZone $zone, int $now): array
    {
        $start = self::parse($input['starts_at'], $zone);
        $end = self::parse($input['ends_at'], $zone);

        return [
            'starts_at' => $start === null ? 'maintenance.error.date' : null,
            'ends_at' => match (true) {
                $end === null => 'maintenance.error.date',
                $start !== null && $end <= $start => 'maintenance.error.order',
                $end <= $now => 'maintenance.error.past',
                $start !== null && $end - $start > self::MAX_SINGLE_SECONDS => 'maintenance.error.too_long',
                default => null,
            },
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, ?string>
     */
    private static function repeatedErrors(array $input): array
    {
        $isIn = static fn (string $value, int $max): bool => preg_match('/\A[1-9][0-9]{0,3}\z/', $value) === 1 && (int) $value <= $max;

        return [
            'start_time' => self::minutes($input['start_time']) === null ? 'maintenance.error.time' : null,
            'duration_minutes' => $isIn($input['duration_minutes'], Schedule::MAX_DURATION_MINUTES) ? null : 'maintenance.error.duration',
            'weekdays' => $input['repetition'] === Schedule::WEEKLY && $input['weekdays'] === [] ? 'maintenance.error.weekdays' : null,
            'month_day' => $input['repetition'] === Schedule::MONTHLY && !$isIn($input['month_day'], 31) ? 'maintenance.error.month_day' : null,
        ];
    }

    /**
     * Leaves out what belongs to another repetition.
     *
     * @param array<string, mixed> $input without errors
     * @return array<string, mixed>
     */
    private static function values(array $input, DateTimeZone $zone): array
    {
        $isOnce = $input['repetition'] === Schedule::ONCE;

        return [
            'name' => $input['name'],
            'repetition' => $input['repetition'],
            'timezone' => $input['timezone'],
            'starts_at' => $isOnce ? self::parse($input['starts_at'], $zone) : null,
            'ends_at' => $isOnce ? self::parse($input['ends_at'], $zone) : null,
            'start_minute' => $isOnce ? null : self::minutes($input['start_time']),
            'duration_minutes' => $isOnce ? null : (int) $input['duration_minutes'],
            'weekdays' => $input['repetition'] === Schedule::WEEKLY ? $input['weekdays'] : [],
            'month_day' => $input['repetition'] === Schedule::MONTHLY ? (int) $input['month_day'] : null,
            'is_announced' => $input['is_announced'],
        ];
    }

    /**
     * @param array<string, mixed> $window
     * @return array<string, mixed> the same with texts for the fields
     */
    private static function texts(array $window): array
    {
        $zone = Schedule::zone($window['timezone']);
        $local = static fn (?int $time): string => $time === null
            ? ''
            : new DateTimeImmutable("@{$time}")->setTimezone($zone)->format(self::DATE_TIME);
        $minute = $window['start_minute'] ?? null;

        return [
            ...$window,
            'starts_at' => $local($window['starts_at']),
            'ends_at' => $local($window['ends_at']),
            'start_time' => $minute === null ? '' : sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60),
            'duration_minutes' => (string) ($window['duration_minutes'] ?? self::DEFAULT_DURATION_MINUTES),
            'month_day' => (string) ($window['month_day'] ?? 1),
        ];
    }

    private static function parse(string $value, DateTimeZone $zone): ?int
    {
        // In UTC every local time exists, so only dates such as 31 February come out differently.
        $time = DateTimeImmutable::createFromFormat('!' . self::DATE_TIME, $value, new DateTimeZone('UTC'));

        return $time !== false && $time->format(self::DATE_TIME) === $value
            ? Schedule::timestamp($time->format('Y-m-d H:i'), $zone)
            : null;
    }

    /** @return int|null minutes since midnight */
    private static function minutes(string $time): ?int
    {
        return preg_match('/\A([01][0-9]|2[0-3]):([0-5][0-9])\z/', $time, $parts) === 1
            ? (int) $parts[1] * 60 + (int) $parts[2]
            : null;
    }
}
