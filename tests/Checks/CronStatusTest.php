<?php

declare(strict_types=1);

use App\Checks\CronStatus;

$status = static fn (array $starts, int $now): CronStatus => CronStatus::fromRuns(
    array_map(static fn (int $start): array => ['started_at' => $start], $starts),
    $now,
);

return [
    'without runs the cron job has never been set up' => function () use ($status): void {
        assertSame(['never', null, null], [$status([], 1)->state, $status([], 1)->lastRunAt, $status([], 1)->intervalMinutes()]);
    },

    'the interval is the median distance' => function () use ($status): void {
        assertSame(null, $status([1000], 1000)->intervalSeconds);
        assertSame(60, $status([10_000, 9_940, 9_879, 9_820, 1_000], 10_000)->intervalSeconds);
        assertSame(5, $status([1_502, 1_200, 900], 1_502)->intervalMinutes());
        assertSame(1, $status([20, 10, 0], 20)->intervalMinutes());
    },

    'a warning needs several missed runs' => function () use ($status): void {
        assertSame('running', $status([1_000, 940], 1_300)->state);
        assertSame('missing', $status([1_000, 940], 1_301)->state);
        assertSame('running', $status([10_000, 9_100], 12_700)->state);
        assertSame('missing', $status([10_000, 9_100], 12_701)->state);
    },

    'a monitor needs a cron job that runs often enough' => function () use ($status): void {
        $everyFiveMinutes = $status([900, 600, 300], 900);
        assertSame([true, true, false], array_map($everyFiveMinutes->isTooSlowFor(...), [60, 120, 300]));
        assertSame(false, $status([75, 0], 75)->isTooSlowFor(60));
        assertSame(false, $status([], 75)->isTooSlowFor(60));
    },
];
