<?php

declare(strict_types=1);

use App\Checks\MonitorEvent;
use App\Checks\MonitorState;

$monitor = static fn (string $state, int $failures = 0, ?int $firstFailedAt = null, int $confirm = 2, int $interval = 300): array => [
    'state' => $state,
    'consecutive_failures' => $failures,
    'first_failed_at' => $firstFailedAt,
    'confirm_failures' => $confirm,
    'interval_seconds' => $interval,
];
/** Returns [state, failures, first failure, event, seconds to the next check]. */
$after = static fn (array $monitor, bool $isOk): array => array_values(
    get_object_vars(MonitorState::after($monitor, $isOk, 1_000)),
);

return [
    'every transition' => function () use ($monitor, $after): void {
        foreach ([
            'pending, success' => [$monitor('pending'), true, ['up', 0, null, null, 300]],
            'pending, first failure' => [$monitor('pending'), false, ['pending', 1, 1_000, null, 60]],
            'pending, confirmed' => [$monitor('pending', 1, 900), false, ['down', 2, 900, MonitorEvent::DOWN, 300]],
            'up, success' => [$monitor('up'), true, ['up', 0, null, null, 300]],
            'up, first failure' => [$monitor('up'), false, ['up', 1, 1_000, null, 60]],
            'up, second of three' => [$monitor('up', 1, 900, 3), false, ['up', 2, 900, null, 60]],
            'up, success after a failure' => [$monitor('up', 1, 900), true, ['up', 0, null, null, 300]],
            'up, confirmed' => [$monitor('up', 2, 900, 3), false, ['down', 3, 900, MonitorEvent::DOWN, 300]],
            'up, one failure is enough' => [$monitor('up', confirm: 1), false, ['down', 1, 1_000, MonitorEvent::DOWN, 300]],
            'down, failure' => [$monitor('down', 5, 900), false, ['down', 6, 900, null, 300]],
            'down, success' => [$monitor('down', 5, 900), true, ['up', 0, null, MonitorEvent::UP, 300]],
        ] as $name => [$before, $isOk, $expected]) {
            assertSame($expected, $after($before, $isOk), $name);
        }
    },

    'only an unconfirmed first failure is tried again' => function () use ($monitor): void {
        $needsRetry = static fn (array $monitor, bool $isOk): bool => MonitorState::after($monitor, $isOk, 1)->needsRetry();
        assertSame(true, $needsRetry($monitor('up'), false));
        assertSame(false, $needsRetry($monitor('up'), true));
        assertSame(false, $needsRetry($monitor('up', 1, 1, 3), false));
        assertSame(false, $needsRetry($monitor('up', confirm: 1), false));
        assertSame(false, $needsRetry($monitor('down', 4, 1), false));
    },
];
