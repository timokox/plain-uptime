<?php

declare(strict_types=1);

use App\Core\Db;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Stats\Statistics;
use App\Stats\Totals;

const HOUR = 3_600;
const DAY = 86_400;
/** Midnight UTC, day 100. */
const START = 100 * DAY;

/** Calls $test with two monitors and $add, which stores results (null: failed, otherwise response time) every 10 minutes. */
$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test): void {
    foreach (['A', 'B'] as $name) {
        $db->insert('monitors', ['name' => $name, 'type' => 'http', 'target' => 'https://example.org', 'next_check_at' => 1, 'created_at' => 1]);
    }
    $add = static function (int $monitorId, int $at, ?int ...$times) use ($db): void {
        foreach ($times as $index => $time) {
            $db->insert('checks', [
                'monitor_id' => $monitorId, 'checked_at' => $at + $index * 600, 'is_ok' => (int) ($time !== null), 'response_ms' => $time ?? 9_999,
            ]);
        }
    };
    $test(new Statistics($db, new StatsRepo($db), new SettingsRepo($db)), $add, $db);
});
$plenty = static fn (): float => 60.0;
$count = static fn (Db $db, string $table): int => $db->value("SELECT COUNT(*) FROM {$table}");

return [
    'uptime is rounded down and empty without checks' => function (): void {
        assertSame([null, null], [(new Totals())->uptime(), (new Totals())->averageMs()]);
        assertSame([100.0, 0.0, 99.99, 66.66], [
            (new Totals(3, 3))->uptime(), (new Totals(3, 0))->uptime(), (new Totals(100_000, 99_999))->uptime(), (new Totals(3, 2))->uptime(),
        ]);
        assertSame(134, (new Totals(3, 3, 3, 401))->averageMs());
    },

    'hours and days match figures worked out by hand' => fn () => $with(function (Statistics $statistics, $add, Db $db) use ($plenty): void {
        $add(1, START, 100, 200, null, 400);
        $add(1, START + 23 * HOUR + 3_599, 50);
        $add(1, START + DAY, null);
        $add(2, START + HOUR, null, null);
        $statistics->maintain(START + DAY + 61, $plenty);
        $columns = 'monitor_id, checks, successes, response_count, response_sum, response_min, response_max';
        assertSame([[1, START, 4, 3, 3, 700, 100, 400], [1, START + 23 * HOUR, 1, 1, 1, 50, 50, 50], [2, START + HOUR, 2, 0, 0, 0, null, null]], array_map(
            array_values(...),
            $db->all('SELECT monitor_id, hour_start, checks, successes, response_count, response_sum, response_min, response_max FROM stats_hourly ORDER BY 1, 2'),
        ));
        assertSame([[1, 5, 4, 4, 750, 50, 400], [2, 2, 0, 0, 0, null, null]], array_map(
            array_values(...),
            $db->all("SELECT {$columns} FROM stats_daily WHERE day_start = " . START . ' ORDER BY 1'),
        ));
    }),

    'totals are the same before and after summing up' => fn () => $with(function (Statistics $statistics, $add) use ($plenty): void {
        $now = START + 2 * DAY + 90;
        $add(1, START, 100);
        $add(1, START + DAY - 1, null);
        $add(1, START + DAY, 100, 300, null);
        $add(1, $now - 60, 200);
        $before = array_map(fn (int $days): array => $statistics->totals($days, $now), Statistics::PERIODS);
        assertSame([75.0, 200, 100, 300], [$before[0][1]->uptime(), $before[0][1]->averageMs(), $before[0][1]->minMs, $before[0][1]->maxMs]);
        assertSame([66.66, 175, false], [$before[1][1]->uptime(), $before[1][1]->averageMs(), isset($before[1][2])]);
        $statistics->maintain($now, $plenty);
        assertSame(true, $before == array_map(fn (int $days): array => $statistics->totals($days, $now), Statistics::PERIODS));
        assertSame([[1], []], [array_keys($statistics->totals(7, $now, 1)), $statistics->totals(7, $now, 2)]);
    }),

    'an hour is summed up only after it has ended, and repeating changes nothing' => fn () => $with(function (Statistics $statistics, $add, Db $db) use ($plenty, $count): void {
        $add(1, START, 100);
        $statistics->maintain(START + HOUR + 59, $plenty);
        assertSame(0, $count($db, 'stats_hourly'));
        $statistics->maintain(START + HOUR + 60, $plenty);
        $statistics->maintain(START + HOUR + 60, $plenty);
        assertSame([1, 1], [$count($db, 'stats_hourly'), $statistics->totals(1, START + HOUR + 60)[1]->checks]);
    }),

    'only summed-up results are deleted, and a backlog is worked off over several runs' => fn () => $with(function (Statistics $statistics, $add, Db $db) use ($plenty, $count): void {
        $add(1, START, 100, 100);
        $add(1, START + 5 * HOUR, 100);
        $now = START + 20 * DAY;
        $statistics->maintain($now, static fn (): float => 1.0);
        assertSame([3, 0], [$count($db, 'checks'), $count($db, 'stats_hourly')]);
        $calls = 0;
        $statistics->maintain($now, static function () use (&$calls): float {
            return ++$calls <= 2 ? 60.0 : 0.0;
        });
        assertSame([3, 1], [$count($db, 'checks'), $count($db, 'stats_hourly')]);
        $statistics->maintain($now, $plenty);
        assertSame([0, 2, 3], [$count($db, 'checks'), $count($db, 'stats_hourly'), $db->value('SELECT checks FROM stats_daily')]);
        assertSame(3, $statistics->totals(30, $now)[1]->checks);
    }),

    'the limits for keeping results and hours are met exactly' => fn () => $with(function (Statistics $statistics, $add, Db $db) use ($plenty): void {
        assertSame(14, $statistics->keptDays());
        $statistics->setKeptDays(7);
        $add(1, START - 1, 100);
        $add(1, START, 100);
        $statistics->maintain(START + 7 * DAY + 120, $plenty);
        assertSame([START], array_column($db->all('SELECT checked_at FROM checks'), 'checked_at'));
        $statistics->maintain(START + 90 * DAY + 120, $plenty);
        assertSame([START], array_column($db->all('SELECT hour_start FROM stats_hourly'), 'hour_start'));
        assertSame(2, $db->value('SELECT COUNT(*) FROM stats_daily'));
    }),

    'a clock that was fast does not stop the statistics' => fn () => $with(function (Statistics $statistics, $add) use ($plenty): void {
        $statistics->maintain(START + 50 * DAY, $plenty);
        $add(1, START + HOUR, 100, null);
        $statistics->maintain(START + HOUR + 1_800, $plenty);
        $statistics->maintain(START + 2 * HOUR + 60, $plenty);
        assertSame(50.0, $statistics->totals(1, START + 2 * HOUR + 60)[1]->uptime());
    }),

    'the history marks half hours with failures and leaves out those without checks' => fn () => $with(function (Statistics $statistics, $add): void {
        $now = START + DAY + 100;
        assertSame(START + 1_800, Statistics::historyStart($now));
        $add(1, START + 1_799, null);
        $add(1, START + 1_800, 100, 100, null);
        $add(1, START + 2 * 1_800, 100);
        $add(1, $now, 100);
        assertSame([1 => [0 => 'down', 1 => 'up', 47 => 'up']], $statistics->history($now));
    }),

    'the chart has the same averages before and after summing up' => fn () => $with(function (Statistics $statistics, $add) use ($plenty): void {
        $now = START + 2 * DAY + 90;
        $add(1, START + DAY, 100, 200, null, 600);
        $add(1, START + 2 * DAY, 50);
        $add(2, START + DAY, 9_000);
        $before = $statistics->responseTimes(1, 7, $now);
        $statistics->maintain($now, $plenty);
        assertSame($before, $statistics->responseTimes(1, 7, $now));
        assertSame([169, 169], [count($before['times']), count($before['values'])]);
        assertSame([300, null, 50], [$before['values'][144], $before['values'][145], $before['values'][168]]);
        assertSame([START + 2 * DAY], array_slice($before['times'], -1));
    }),

    'a single day is drawn from single checks and no period has too many points' => fn () => $with(function (Statistics $statistics, $add) use ($plenty): void {
        $now = START + 2 * DAY + 90;
        $add(1, START + 2 * DAY - 7_200, 100, 300);
        $statistics->maintain($now, $plenty);
        assertSame([100, 300], array_values(array_filter($statistics->responseTimes(1, 1, $now)['values'])));
        foreach (Statistics::PERIODS as $days) {
            assertTrue(count($statistics->responseTimes(1, $days, $now)['times']) <= 361, "$days days");
        }
    }),
];
