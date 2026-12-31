<?php

declare(strict_types=1);

use App\Maintenance\Schedule;

$at = static fn (string $time, string $zone = 'UTC'): int => new DateTimeImmutable($time, new DateTimeZone($zone))->getTimestamp();
$repeated = static fn (string $repetition, string $time, int $minutes, array $more = [], string $zone = 'Europe/Berlin'): Schedule => new Schedule([
    'repetition' => $repetition, 'timezone' => $zone, 'starts_at' => null, 'ends_at' => null,
    'start_minute' => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3), 'duration_minutes' => $minutes,
    'weekdays' => [], 'month_day' => null, ...$more,
]);
/** All windows of a period in UTC, such as "03-27 21:00 - 03-27 22:00". */
$list = static fn (Schedule $schedule, string $from, string $until): array => array_map(
    static fn (array $one): string => gmdate('m-d H:i', $one['start']) . ' - ' . gmdate('m-d H:i', $one['end']),
    $schedule->during($at($from), $at($until)),
);

return [
    'a single window includes its start but not its end' => function (): void {
        $schedule = new Schedule(['repetition' => 'once', 'starts_at' => 100, 'ends_at' => 200]);
        $isDuring = static fn (int $from, int $until): bool => $schedule->during($from, $until) !== [];
        assertSame([false, true, true, false, true], [$isDuring(99, 99), $isDuring(100, 100), $isDuring(199, 199), $isDuring(200, 300), $isDuring(50, 300)]);
        assertSame([['start' => 100, 'end' => 200], ['start' => 100, 'end' => 200], null], [$schedule->next(1), $schedule->next(150), $schedule->next(200)]);
    },

    'daily windows keep their local time and cross midnight' => function () use ($repeated, $list): void {
        $schedule = $repeated('daily', '23:00', 120);
        assertSame(['01-01 22:00 - 01-02 00:00', '01-02 22:00 - 01-03 00:00'], $list($schedule, '2027-01-01 23:59', '2027-01-02 22:00'));
        assertSame([], $list($schedule, '2027-01-02 00:00', '2027-01-02 21:59'));
        assertSame(['03-27 22:00 - 03-28 00:00', '03-28 21:00 - 03-28 23:00'], $list($schedule, '2027-03-27 12:00', '2027-03-29 12:00'));
    },

    'an hour that is skipped moves the window, and its duration stays' => function () use ($repeated, $list): void {
        $schedule = $repeated('daily', '02:30', 60);
        assertSame(['03-27 01:30 - 03-27 02:30', '03-28 01:30 - 03-28 02:30', '03-29 00:30 - 03-29 01:30'], $list($schedule, '2027-03-27 00:00', '2027-03-29 12:00'));
    },

    'an hour that exists twice means the first' => function () use ($repeated, $list): void {
        assertSame(['10-31 00:30 - 10-31 01:30'], $list($repeated('daily', '02:30', 60), '2027-10-30 12:00', '2027-10-31 12:00'));
        assertSame(['10-31 00:00 - 10-31 01:00'], $list($repeated('daily', '01:00', 60, zone: 'Europe/London'), '2027-10-30 12:00', '2027-10-31 12:00'));
        assertSame(gmmktime(14, 45, 0, 4, 3, 2027), Schedule::timestamp('2027-04-04 01:45', new DateTimeZone('Australia/Lord_Howe')));
    },

    'the weekday is that of the start in the time zone of the window' => function () use ($repeated, $list): void {
        // 4 January 2027 is a Monday.
        assertSame(
            ['01-03 23:30 - 01-04 23:30', '01-07 23:30 - 01-08 23:30', '01-10 23:30 - 01-11 23:30'],
            $list($repeated('weekly', '00:30', 1440, ['weekdays' => [1, 5]]), '2027-01-03 00:00', '2027-01-11 00:00'),
        );
        assertSame(['01-04 11:00 - 01-04 12:00'], $list($repeated('weekly', '01:00', 60, ['weekdays' => [2]], 'Pacific/Kiritimati'), '2027-01-01 00:00', '2027-01-08 00:00'));
    },

    'short months use their last day' => function () use ($repeated, $list): void {
        assertSame(
            ['01-31 10:00 - 01-31 11:00', '02-28 10:00 - 02-28 11:00', '03-31 10:00 - 03-31 11:00', '04-30 10:00 - 04-30 11:00'],
            $list($repeated('monthly', '10:00', 60, ['month_day' => 31], 'UTC'), '2027-01-01 00:00', '2027-05-01 00:00'),
        );
    },

    'the next window is found up to a month ahead' => function () use ($repeated, $at): void {
        $monthly = $repeated('monthly', '10:00', 60, ['month_day' => 1], 'UTC');
        assertSame($at('2027-02-01 10:00'), $monthly->next($at('2027-01-01 11:00'))['start']);
        assertSame($at('2027-01-01 10:00'), $monthly->next($at('2027-01-01 10:59'))['start'], 'the current one');
        assertSame($at('2027-01-31 10:00'), $repeated('monthly', '10:00', 60, ['month_day' => 31], 'UTC')->next($at('2026-12-31 11:00'))['start']);
    },

    'an unknown time zone counts as UTC' => function () use ($repeated, $list): void {
        assertSame(['01-01 10:00 - 01-01 11:00'], $list($repeated('daily', '10:00', 60, zone: 'Mars/Olympus'), '2027-01-01 00:00', '2027-01-01 23:00'));
    },
];
