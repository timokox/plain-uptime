<?php

declare(strict_types=1);

use App\Core\Db;
use App\Repos\CronRunRepo;
use App\Repos\IncidentRepo;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Stats\Statistics;
use App\Status\Health;
use App\Status\StatusReport;

const TODAY = 200 * 86_400;

/** Calls $test with a page that shows monitor 1 of 2. */
$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test): void {
    foreach (['a', 'b'] as $name) {
        $db->insert('monitors', ['name' => "secret-{$name}", 'type' => 'http', 'target' => "https://secret-{$name}.example", 'state' => 'up', 'next_check_at' => 1, 'created_at' => 1]);
    }
    $pages = new StatusPageRepo($db);
    $id = $pages->create(['slug' => 's', 'title' => 'S', 'locale' => 'en', 'timezone' => 'UTC', 'is_indexed' => 0, 'password_hash' => null, 'accent' => null, 'logo' => null], [1 => 'Website'], 1);
    $statistics = new Statistics($db, new StatsRepo($db), new SettingsRepo($db));
    $runs = new CronRunRepo($db);
    $add = static function (int $monitor, int $at, int $good, int $bad = 0) use ($db): void {
        for ($i = 0; $i < $good + $bad; $i++) {
            $db->insert('checks', ['monitor_id' => $monitor, 'checked_at' => $at + $i, 'is_ok' => (int) ($i < $good), 'error' => 'secret_error', 'detail' => 'secret detail']);
        }
    };
    $test(new StatusReport($pages, new StatusMessageRepo($db), $statistics, $runs, testMaintenance($db)), $id, $add, $db, $statistics, $runs);
});

return [
    'the overall state follows the monitors that are being checked' => function (): void {
        $of = static fn (array $states, bool $isCurrent = true): Health => Health::of($states, $isCurrent);
        assertSame(Health::Up, $of(['up', 'paused', 'pending']));
        assertSame(Health::Partial, $of(['up', 'down']));
        assertSame([Health::Partial, Health::Down, Health::Unknown], [
            Health::of(['up'], true, true), Health::of(['down'], true, true), Health::of(['up'], false, true),
        ]);
        assertSame(Health::Down, $of(['down', 'paused']));
        assertSame(Health::Unknown, $of(['paused', 'pending']));
        assertSame(Health::Unknown, $of([]));
        assertSame(Health::Unknown, $of(['up', 'down'], false));
    },

    'maintenance counts as neither up nor down' => function (): void {
        $of = static fn (array $states, bool $isCurrent = true, bool $hasMessage = false): Health => Health::of($states, $isCurrent, $hasMessage);
        assertSame([Health::Maintenance, Health::Maintenance], [$of(['up', 'maintenance']), $of(['maintenance', 'paused'])]);
        assertSame([Health::Partial, Health::Partial], [$of(['down', 'maintenance']), $of(['down', 'up', 'maintenance'])]);
        assertSame([Health::Partial, Health::Unknown], [$of(['maintenance'], true, true), $of(['maintenance'], false)]);
    },

    'a page shows and announces maintenance with public names only' => fn () => $with(function (StatusReport $report, int $id, $add, Db $db, $statistics, CronRunRepo $runs): void {
        $week = StatusReport::ANNOUNCED_DAYS * 86_400;
        addTestWindow($db, 1, TODAY + $week, TODAY + $week + 60);
        addTestWindow($db, 1, TODAY + 100, TODAY + 200);
        addTestWindow($db, 1, TODAY + 300, TODAY + 400, isAnnounced: false);
        addTestWindow($db, 1, TODAY - 200, TODAY - 100);
        addTestWindow($db, 2, TODAY, TODAY + 1_000);
        $at = static function (int $second) use ($report, $id, $runs): array {
            $runs->start('cli', TODAY + $second);
            $data = $report->of($id, TODAY + $second);
            assertTrue(!str_contains(json_encode($data, JSON_THROW_ON_ERROR), 'secret'));
            assertSame($data['health'], $report->health($id, TODAY + $second));
            return [$data['health'], $data['monitors'][0]['state'], array_map(static fn (array $one): int => $one['start'] - TODAY, $data['maintenance'])];
        };
        assertSame([Health::Up, 'up', [100]], $at(-1), 'the other one is more than a week away');
        assertSame([Health::Up, 'up', [100, $week]], $at(99));
        assertSame([Health::Maintenance, 'maintenance', [100, $week]], $at(100));
        assertSame([Health::Maintenance, 'maintenance', [100, $week]], $at(199));
        assertSame([Health::Up, 'up', [$week]], $at(200));
        assertSame([Health::Maintenance, 'maintenance', [$week]], $at(300), 'without an announcement');
        assertSame([['start' => TODAY + $week, 'end' => TODAY + $week + 60, 'names' => ['Website']]], $report->of($id, TODAY + 300)['maintenance']);
        $db->run("UPDATE monitors SET state = 'down'");
        assertSame([Health::Down, 'down', [$week]], $at(350));
    }),

    'without the cron job nothing looks fine' => fn () => $with(function (StatusReport $report, int $id, $add, Db $db, $statistics, CronRunRepo $runs): void {
        assertSame(Health::Unknown, $report->health($id, TODAY));
        $runs->start('cli', TODAY - 60);
        assertSame([Health::Up, 'up'], [$report->health($id, TODAY), $report->of($id, TODAY)['monitors'][0]['state']]);
        $later = TODAY + 3_600;
        assertSame([Health::Unknown, 'unknown'], [$report->health($id, $later), $report->of($id, $later)['monitors'][0]['state']]);
    }),

    'days are the same before, while and after they are summed up' => fn () => $with(function (StatusReport $report, int $id, $add, Db $db, Statistics $statistics): void {
        $add(1, TODAY - 90 * 86_400 + 5, 0, 9);
        $add(1, TODAY - 89 * 86_400 + 5, 10);
        $add(1, TODAY - 86_400 + 5, 1, 1);
        $add(1, TODAY - 5, 1);
        $add(1, TODAY + 5, 99, 1);
        $add(1, TODAY + 7_300, 100);
        $add(2, TODAY + 5, 0, 5);
        $now = TODAY + 7_500;
        $before = $report->of($id, $now)['monitors'][0];

        $states = array_column($before['days'], 'state', 'start');
        assertSame(StatusReport::DAYS, count($states));
        assertSame([TODAY - 89 * 86_400, TODAY], [array_key_first($states), array_key_last($states)]);
        assertSame(['up', 'none', 'down', 'partial'], [
            $states[TODAY - 89 * 86_400], $states[TODAY - 88 * 86_400], $states[TODAY - 86_400], $states[TODAY],
        ]);
        assertSame([2, 99.06], [$before['troubled'], $before['uptime']]);

        $limit = 0;
        // Stops in the middle of the hours, continues later.
        $statistics->maintain($now, static function () use (&$limit): float { return $limit++ < 700 ? 60.0 : 0.0; });
        assertSame($before, $report->of($id, $now)['monitors'][0]);
        $statistics->maintain($now, static fn (): float => 60.0);
        assertSame($before, $report->of($id, $now)['monitors'][0]);
    }),

    'nothing internal gets into the report' => fn () => $with(function (StatusReport $report, int $id, $add, Db $db): void {
        $add(1, TODAY - 100, 1, 3);
        (new IncidentRepo($db))->open(1, TODAY - 90, 'secret_error', 'secret detail');
        $data = $report->of($id, TODAY);
        assertSame(['Website'], array_column($data['incidents'], 'name'));
        assertTrue(!str_contains(json_encode($data, JSON_THROW_ON_ERROR), 'secret'));
    }),
];
