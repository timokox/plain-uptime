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
];
