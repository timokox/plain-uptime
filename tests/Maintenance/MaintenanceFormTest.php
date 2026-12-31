<?php

declare(strict_types=1);

use App\Maintenance\MaintenanceForm;

/** 1 January 2027, 12:00 UTC. */
const NOW = 1_798_804_800;

$post = [
    'name' => ' Updates ', 'repetition' => 'once', 'timezone' => 'Europe/Berlin', 'starts_at' => '2027-01-02T22:00',
    'ends_at' => '2027-01-03T01:30', 'start_time' => '', 'duration_minutes' => '', 'month_day' => '', 'monitors' => ['2', '9'], 'groups' => ['2024', 'gone'], 'is_announced' => '1',
];
$validate = static fn (array $changes = []): array => MaintenanceForm::validate($changes + $post, [1, 2], ['2024', 'Web'], NOW);
$errors = static fn (array $changes): array => $validate($changes)['errors'];

return [
    'a single window is stored in UTC, and unknown monitors and groups are ignored' => function () use ($validate): void {
        $result = $validate();
        assertSame([], $result['errors']);
        assertSame([
            'name' => 'Updates', 'repetition' => 'once', 'timezone' => 'Europe/Berlin', 'starts_at' => gmmktime(21, 0, 0, 1, 2, 2027),
            'ends_at' => gmmktime(0, 30, 0, 1, 3, 2027), 'start_minute' => null, 'duration_minutes' => null, 'weekdays' => [], 'month_day' => null, 'is_announced' => 1,
        ], $result['values']);
        assertSame([[2], ['2024']], [$result['input']['monitors'], $result['input']['groups']]);
        $shown = MaintenanceForm::fromWindow([...$result['values'], 'monitors' => [], 'groups' => []]);
        assertSame(['2027-01-02T22:00', '2027-01-03T01:30'], [$shown['starts_at'], $shown['ends_at']]);
    },

    'the announcement can be switched off' => function () use ($validate): void {
        assertSame([1, 0, 0], array_map(
            static fn (mixed $value): int => $validate(['is_announced' => $value])['values']['is_announced'],
            ['1', '', ['1']],
        ));
        assertSame(1, MaintenanceForm::defaults('UTC', NOW)['is_announced']);
    },

    'a repeated window keeps only what belongs to it' => function () use ($validate): void {
        $more = ['start_time' => '23:05', 'duration_minutes' => '1440', 'weekdays' => ['7', '1', '8', 'x'], 'month_day' => '31'];
        $pick = static fn (string $repetition): array => array_values(array_intersect_key(
            $validate(['repetition' => $repetition] + $more)['values'],
            array_flip(['starts_at', 'ends_at', 'start_minute', 'duration_minutes', 'weekdays', 'month_day']),
        ));
        assertSame([null, null, 1385, 1440, [], null], $pick('daily'));
        assertSame([null, null, 1385, 1440, [1, 7], null], $pick('weekly'));
        assertSame([null, null, 1385, 1440, [], 31], $pick('monthly'));
    },

    'wrong dates are errors' => function () use ($errors): void {
        foreach (['', 'x', '2027-02-31T10:00', '2027-01-02 22:00', '2027-01-02T24:00', "2027-01-02T22:00\n:"] as $value) {
            assertSame(['starts_at' => 'maintenance.error.date'], $errors(['starts_at' => $value]), $value);
        }
        assertSame(['ends_at' => 'maintenance.error.order'], $errors(['ends_at' => '2027-01-02T22:00']));
        assertSame(['ends_at' => 'maintenance.error.past'], $errors(['starts_at' => '2027-01-01T10:00', 'ends_at' => '2027-01-01T13:00']));
        assertSame([], $errors(['starts_at' => '2027-01-01T10:00', 'ends_at' => '2027-01-01T13:01']), 'a start in the past is fine');
        assertSame(['ends_at' => 'maintenance.error.too_long'], $errors(['ends_at' => '2072-01-03T01:30']));
    },

    'wrong times and days are errors' => function () use ($errors): void {
        $repeated = ['repetition' => 'daily', 'start_time' => '10:00', 'duration_minutes' => '60'];
        assertSame([], $errors($repeated));
        foreach (['', '24:00', '10:60', '1:00', '10:00:00'] as $time) {
            assertSame(['start_time' => 'maintenance.error.time'], $errors(['start_time' => $time] + $repeated), $time);
        }
        foreach (['', '0', '-5', '1441', '1.5', '99999'] as $minutes) {
            assertSame(['duration_minutes' => 'maintenance.error.duration'], $errors(['duration_minutes' => $minutes] + $repeated), $minutes);
        }
        assertSame(['weekdays' => 'maintenance.error.weekdays'], $errors(['repetition' => 'weekly', 'weekdays' => ['8']] + $repeated));
        foreach (['', '0', '32'] as $day) {
            assertSame(['month_day' => 'maintenance.error.month_day'], $errors(['repetition' => 'monthly', 'month_day' => $day] + $repeated), $day);
        }
    },

    'name, repetition, time zone and at least one monitor or group are required' => function () use ($errors): void {
        assertSame(['name' => 'form.error.required'], $errors(['name' => ' ']));
        assertSame(['name' => 'monitors.error.name'], $errors(['name' => str_repeat('a', 101)]));
        assertSame(['timezone' => 'form.error.timezone'], $errors(['timezone' => 'Mars']));
        assertSame(['monitors' => 'maintenance.error.monitors'], $errors(['monitors' => ['9'], 'groups' => 'x']));
        assertSame('maintenance.error.repetition', $errors(['repetition' => 'yearly'])['repetition']);
    },

    'a new window starts with the next full hour' => function (): void {
        $input = MaintenanceForm::defaults('Europe/Berlin', NOW + 5);
        assertSame(['2027-01-01T14:00', '2027-01-01T15:00', '60'], [$input['starts_at'], $input['ends_at'], $input['duration_minutes']]);
    },
];
