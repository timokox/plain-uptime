<?php

declare(strict_types=1);

use App\Core\Db;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;

$create = static fn (Db $db, string $name): int => (new MonitorRepo($db))->create(MonitorRepo::TYPE_HTTP, [
    'name' => $name,
    'target' => 'https://example.org/',
    'interval_seconds' => 300,
    'timeout_seconds' => 10,
    'confirm_failures' => 2,
    'settings' => [],
], 0, 0);

return [
    'incidents are listed newest first, page by page and per monitor' => fn () => withMigratedDb(function (Db $db) use ($create): void {
        $incidents = new IncidentRepo($db);
        [$shop, $blog] = [$create($db, 'Shop'), $create($db, 'Blog')];
        $incidents->open($shop, 100, 'dns', null);
        $incidents->endOpen($shop, 160, IncidentRepo::END_RECOVERED);
        $incidents->open($blog, 200, 'dns', null);
        $incidents->open($shop, 300, 'timeout', null);

        $summary = static fn (array $rows): array => array_map(
            static fn (array $row): array => [$row['monitor_name'], $row['started_at'], $row['duration_seconds']],
            $rows,
        );
        assertSame([['Shop', 300, 700], ['Blog', 200, 800]], $summary($incidents->latest(1_000, 2)));
        assertSame([['Shop', 100, 60]], $summary($incidents->latest(1_000, 2, 2)));
        assertSame([300, 100], array_column($incidents->ofMonitor($shop, 1_000, 5), 'started_at'));
    }),

    'a clock that was set back gives no negative duration' => fn () => withMigratedDb(function (Db $db) use ($create): void {
        $incidents = new IncidentRepo($db);
        $id = $create($db, 'Shop');
        $incidents->open($id, 100, 'dns', null);
        assertSame(0, $incidents->ofMonitor($id, 50, 1)[0]['duration_seconds']);
        $incidents->endOpen($id, 50, IncidentRepo::END_RECOVERED);
        assertSame(100, $incidents->ofMonitor($id, 500, 1)[0]['ended_at']);
    }),

    'a monitor has at most one open incident' => fn () => withMigratedDb(function (Db $db) use ($create): void {
        $incidents = new IncidentRepo($db);
        $id = $create($db, 'Shop');
        $incidents->open($id, 100, 'dns', null);
        assertThrows(PDOException::class, fn () => $incidents->open($id, 200, 'dns', null));
        assertSame(null, $incidents->endOpen($create($db, 'Blog'), 300, IncidentRepo::END_PAUSED));
    }),

    'open incidents come with the longest first' => fn () => withMigratedDb(function (Db $db) use ($create): void {
        $incidents = new IncidentRepo($db);
        $incidents->open($create($db, 'Shop'), 300, 'dns', null);
        $incidents->open($create($db, 'Blog'), 200, 'dns', null);
        $ended = $create($db, 'Ended');
        $incidents->open($ended, 100, 'dns', null);
        $incidents->endOpen($ended, 150, IncidentRepo::END_RECOVERED);
        assertSame([['Blog', 800], ['Shop', 700]], array_map(
            static fn (array $row): array => [$row['monitor_name'], $row['duration_seconds']],
            $incidents->ongoing(1_000),
        ));
    }),

    'outages of a period are cut to it' => fn () => withMigratedDb(function (Db $db) use ($create): void {
        $incidents = new IncidentRepo($db);
        $id = $create($db, 'Shop');
        foreach ([[100, 200], [300, 500], [600, 700], [800, null]] as [$start, $end]) {
            $incidents->open($id, $start, 'dns', null);
            if ($end !== null) {
                $incidents->endOpen($id, $end, IncidentRepo::END_RECOVERED);
            }
        }
        $incidents->open($create($db, 'Blog'), 650, 'dns', null);
        assertSame([[400, 500], [600, 700], [800, 1_000]], array_map(array_values(...), $incidents->during($id, 400, 1_000)));
        assertSame([[900, 1_000]], array_map(array_values(...), $incidents->during($id, 900, 1_000)));
    }),
];
