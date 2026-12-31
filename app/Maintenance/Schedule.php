<?php

declare(strict_types=1);

namespace App\Maintenance;

use DateTimeImmutable;
use DateTimeZone;

/**
 * When a maintenance window takes place. Knows neither the database nor the clock. A window includes its
 * first second, but not its last.
 */
final readonly class Schedule
{
    public const string ONCE = 'once';
    public const string DAILY = 'daily';
    public const string WEEKLY = 'weekly';
    public const string MONTHLY = 'monthly';
    public const array REPETITIONS = [self::ONCE, self::DAILY, self::WEEKLY, self::MONTHLY];

    public const int MAX_DURATION_MINUTES = 1440;

    private const int DAY = 86_400;
    /** Longer than any gap between two windows, which is a month at most. */
    private const int SEARCHED_DAYS = 32;
    /** Lengths of the hour that exists twice when clocks are set back. Lord Howe Island uses half an hour. */
    private const array REPEATED_SECONDS = [3600, 1800];

    /** @param array<string, mixed> $window see MaintenanceRepo */
    public function __construct(private array $window)
    {
    }

    /**
     * @return list<array{start: int, end: int}> all that share at least a moment with the period, in order
     */
    public function during(int $from, int $until): array
    {
        $all = $this->window['repetition'] === self::ONCE
            ? [['start' => $this->window['starts_at'], 'end' => $this->window['ends_at']]]
            : $this->repeated($from, $until);

        return array_values(array_filter(
            $all,
            static fn (array $one): bool => $one['start'] <= $until && $one['end'] > $from,
        ));
    }

    /** @return array{start: int, end: int}|null the current one or the next, null when there is none any more */
    public function next(int $now): ?array
    {
        $until = $this->window['repetition'] === self::ONCE ? PHP_INT_MAX : $now + self::SEARCHED_DAYS * self::DAY;

        return $this->during($now, $until)[0] ?? null;
    }

    /**
     * A local time that is skipped when clocks are set forward moves on by the same hour. One that exists
     * twice means the first, whatever the version of PHP prefers.
     *
     * @param string $time such as "2027-10-31 02:30"
     */
    public static function timestamp(string $time, DateTimeZone $zone): int
    {
        $timestamp = new DateTimeImmutable($time, $zone)->getTimestamp();
        foreach (self::REPEATED_SECONDS as $seconds) {
            $earlier = new DateTimeImmutable('@' . ($timestamp - $seconds))->setTimezone($zone);
            if ($earlier->format('Y-m-d H:i') === $time) {
                return $timestamp - $seconds;
            }
        }

        return $timestamp;
    }

    /** Names can disappear with an update of PHP. */
    public static function zone(string $name): DateTimeZone
    {
        return new DateTimeZone(in_array($name, DateTimeZone::listIdentifiers(), true) ? $name : 'UTC');
    }

    /** @return list<array{start: int, end: int}> */
    private function repeated(int $from, int $until): array
    {
        $zone = self::zone($this->window['timezone']);
        $time = sprintf('%02d:%02d', intdiv($this->window['start_minute'], 60), $this->window['start_minute'] % 60);
        $seconds = $this->window['duration_minutes'] * 60;
        // Noon, so that no change of the clocks leads to another day. One day more on both sides, because the
        // days of the time zone are not those of UTC.
        $day = new DateTimeImmutable('@' . ($from - $seconds - self::DAY))->setTimezone($zone)->setTime(12, 0);
        $last = $until + self::DAY;

        $all = [];
        for (; $day->getTimestamp() <= $last; $day = $day->modify('+1 day')) {
            if ($this->isOn($day)) {
                $start = self::timestamp($day->format('Y-m-d') . ' ' . $time, $zone);
                $all[] = ['start' => $start, 'end' => $start + $seconds];
            }
        }

        return $all;
    }

    private function isOn(DateTimeImmutable $day): bool
    {
        return match ($this->window['repetition']) {
            self::DAILY => true,
            self::WEEKLY => in_array((int) $day->format('N'), $this->window['weekdays'], true),
            // Short months use their last day.
            self::MONTHLY => (int) $day->format('j') === min($this->window['month_day'], (int) $day->format('t')),
            default => false,
        };
    }
}
