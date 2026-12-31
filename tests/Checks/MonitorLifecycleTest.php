<?php

declare(strict_types=1);

use App\Checks\CheckResult;
use App\Checks\MonitorEvent;
use App\Checks\MonitorLifecycle;
use App\Core\Db;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;

$values = [
    'name' => 'Shop',
    'target' => 'https://example.org/',
    'interval_seconds' => 300,
    'timeout_seconds' => 10,
    'confirm_failures' => 2,
    'reminder_seconds' => 3_600,
    'settings' => ['method' => 'GET'],
];
/** Calls $test with a monitor and $check, which records a result (null for success, otherwise the error). */
$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test, $values): void {
    $monitors = new MonitorRepo($db);
    $events = new ArrayObject();
    $lifecycle = new MonitorLifecycle($db, $monitors, new IncidentRepo($db), testMaintenance($db), static function (MonitorEvent $event) use ($events): void {
        $events[] = [$event->type, $event->incidentId, $event->occurredAt];
    });
    $id = $monitors->create(MonitorRepo::TYPE_HTTP, $values, 0, 0);
    $check = static fn (int $at, ?string $error = null, ?int $status = null) => $lifecycle->record(
        $monitors->find($id),
        new CheckResult($error === null, statusCode: $status, error: $error),
        $at,
        $at,
    );
    $test($db, $lifecycle, $check, $events, $id);
});

return [
    'a manual check counts only as the first success' => fn () => $with(function (Db $db, $lifecycle, $check, $events, int $id): void {
        $monitors = new MonitorRepo($db);
        $manual = static fn (int $at, ?string $error = null) => $lifecycle->record(
            $monitors->find($id),
            new CheckResult($error === null, error: $error),
            $at,
            $at,
            isManual: true,
        );
        $count = static fn (): int => $db->value('SELECT COUNT(*) FROM checks');
        assertSame([null, 'pending', 0], [$manual(10, 'timeout'), $monitors->find($id)['state'], $count()]);
        $manual(20);
        assertSame(['up', 320, 1], [$monitors->find($id)['state'], $monitors->find($id)['next_check_at'], $count()]);
        assertSame([null, 1], [$manual(30), $count()]);
        $check(400, 'timeout');
        $check(460, 'timeout');
        assertSame([null, 'down'], [$manual(500), $monitors->find($id)['state']]);
        assertSame(1, count($events), 'no recovery without a message');
    }),

    'a single failure creates no incident' => fn () => $with(function (Db $db, $lifecycle, $check, $events): void {
        $check(100);
        $check(400, 'timeout');
        $check(460);
        assertSame([[], 0], [(array) $events, $db->value('SELECT COUNT(*) FROM incidents')]);
    }),

    'a lasting outage creates exactly one incident with the right duration and first cause' => fn () => $with(
        function (Db $db, $lifecycle, $check, $events): void {
            $check(100);
            $check(400, 'status', 503);
            $check(460, 'timeout');
            $check(760, 'dns');
            $check(1_060);
            $check(1_360);
            assertSame(
                [['started_at' => 400, 'ended_at' => 1_060, 'end_reason' => 'recovered', 'cause' => 'status', 'detail' => 'HTTP 503']],
                $db->all('SELECT started_at, ended_at, end_reason, cause, detail FROM incidents'),
            );
            assertSame([['monitor.down', 1, 460], ['monitor.up', 1, 1_060]], (array) $events);
        },
    ),

    'a second outage gets its own incident' => fn () => $with(function (Db $db, $lifecycle, $check): void {
        foreach ([[1, 'dns'], [2, 'dns'], [3, null], [4, 'dns'], [5, 'dns']] as [$at, $error]) {
            $check($at, $error);
        }
        assertSame([3, null], array_column($db->all('SELECT ended_at FROM incidents ORDER BY id'), 'ended_at'));
    }),

    'pausing ends the incident without reporting a recovery' => fn () => $with(function (Db $db, $lifecycle, $check, $events, int $id): void {
        $check(1, 'dns');
        $check(2, 'dns');
        $lifecycle->pause($id, 50);
        assertSame([50, 'paused'], array_values($db->one('SELECT ended_at, end_reason FROM incidents')));
        assertSame(1, count($events));
        assertSame(null, $check(60), 'result for a paused monitor');
        (new MonitorRepo($db))->resume($id, 70);
        $check(80);
        assertSame(1, count($events));
    }),

    'a new address starts over, other changes do not' => fn () => $with(
        function (Db $db, $lifecycle, $check, $events, int $id) use ($values): void {
            $monitors = new MonitorRepo($db);
            $check(1, 'dns');
            $check(2, 'dns');
            $lifecycle->update($monitors->find($id), [...$values, 'name' => 'New'], 40);
            assertSame('down', $monitors->find($id)['state']);
            $lifecycle->update($monitors->find($id), [...$values, 'target' => 'https://example.net/'], 50);
            $monitor = $monitors->find($id);
            assertSame(['pending', 0, null, 50], [
                $monitor['state'], $monitor['consecutive_failures'], $monitor['first_failed_at'], $monitor['next_check_at'],
            ]);
            assertSame([50, 'changed'], array_values($db->one('SELECT ended_at, end_reason FROM incidents')));
            assertSame(1, count($events));
        },
    ),

    'a paused monitor stays paused with a new address' => fn () => $with(
        function (Db $db, $lifecycle, $check, $events, int $id) use ($values): void {
            $monitors = new MonitorRepo($db);
            $lifecycle->pause($id, 1);
            $lifecycle->update($monitors->find($id), [...$values, 'target' => 'https://example.net/'], 2);
            assertSame('paused', $monitors->find($id)['state']);
        },
    ),

    'the result of a check is dropped when the monitor changed or disappeared meanwhile' => fn () => $with(
        function (Db $db, $lifecycle, $check, $events, int $id) use ($values): void {
            $monitors = new MonitorRepo($db);
            $before = $monitors->find($id);
            $lifecycle->update($before, [...$values, 'target' => 'https://example.net/'], 5);
            assertSame(null, $lifecycle->record($before, new CheckResult(true), 6, 6));
            $before = $monitors->find($id);
            $monitors->delete($id);
            assertSame(null, $lifecycle->record($before, new CheckResult(true), 7, 7));
            assertSame(0, $db->value('SELECT COUNT(*) FROM checks'));
        },
    ),

    'each certificate gets one warning, and only once it ends soon' => fn () => $with(
        function (Db $db, MonitorLifecycle $lifecycle, $check, $events, int $id) use ($values): void {
            $monitors = new MonitorRepo($db);
            $day = 86_400;
            $db->run("UPDATE monitors SET settings = '{\"warn_days\":14}'");
            $see = static function (int $at, ?int $expiresAt, ?string $error = null) use ($lifecycle, $monitors, $id): void {
                $lifecycle->record($monitors->find($id), new CheckResult($error === null, error: $error, expiresAt: $expiresAt), $at, $at);
            };
            $see(1, 14 * $day + 2);
            assertSame([[], 14 * $day + 2], [(array) $events, $monitors->find($id)['expires_at']]);
            $see(2, 14 * $day + 2);
            $see(3, 14 * $day + 2);
            assertSame([['monitor.expiring', null, 2]], (array) $events);
            // A second server behind the same name, whose certificate ends earlier, and then both in turn.
            $see(4, 10 * $day);
            $see(5, 14 * $day + 2);
            assertSame(1, count($events));
            // The new certificate is fine at first.
            $see(6, 90 * $day);
            $see(77 * $day, 90 * $day);
            assertSame([2, ['monitor.expiring', null, 77 * $day]], [count($events), $events[1]]);
            assertSame(['up', 0], [$monitors->find($id)['state'], $db->value('SELECT COUNT(*) FROM incidents')]);
            // A failure tells nothing about the end.
            $see(77 * $day + 1, null, 'timeout');
            assertSame(90 * $day, $monitors->find($id)['expires_at']);
            // Another target starts over.
            $lifecycle->update($monitors->find($id), [...$values, 'target' => 'example.net:443', 'settings' => ['warn_days' => 14]], 77 * $day);
            assertSame([null, null], [$monitors->find($id)['expires_at'], $monitors->find($id)['warned_expires_at']]);
            $see(77 * $day + 2, 80 * $day);
            assertSame(3, count($events));
        },
    ),

    'a warning that nobody would get is left to the cron job' => fn () => $with(function (Db $db, $lifecycle, $check, $events, int $id): void {
        $monitors = new MonitorRepo($db);
        $db->run("UPDATE monitors SET settings = '{\"warn_days\":14}'");
        $result = new CheckResult(true, expiresAt: 100);
        (new MonitorLifecycle($db, $monitors, new IncidentRepo($db), testMaintenance($db)))->record($monitors->find($id), $result, 1, 1, isManual: true);
        assertSame([100, null], [$monitors->find($id)['expires_at'], $monitors->find($id)['warned_expires_at']]);
        $lifecycle->record($monitors->find($id), $result, 2, 2);
        assertSame([['monitor.expiring', null, 2]], (array) $events);
    }),

    'state, incident and event are saved together or not at all' => fn () => withMigratedDb(function (Db $db) use ($values): void {
        $monitors = new MonitorRepo($db);
        $id = $monitors->create(MonitorRepo::TYPE_HTTP, [...$values, 'confirm_failures' => 1], 0, 0);
        $lifecycle = new MonitorLifecycle($db, $monitors, new IncidentRepo($db), testMaintenance($db), fn () => throw new RuntimeException('full'));
        assertThrows(RuntimeException::class, fn () => $lifecycle->record($monitors->find($id), new CheckResult(false, error: 'dns'), 1, 1));
        assertSame(['pending', 0, 0], [
            $monitors->find($id)['state'],
            $db->value('SELECT COUNT(*) FROM incidents'),
            $db->value('SELECT COUNT(*) FROM checks'),
        ]);
    }),
];
