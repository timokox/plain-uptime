<?php

declare(strict_types=1);

use App\Checks\CheckResult;
use App\Checks\Heartbeats;
use App\Checks\MonitorLifecycle;
use App\Core\Db;
use App\Notify\ChannelException;
use App\Notify\Notifier;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Stats\Statistics;

/** A full hour. All times below are minutes from here, and the window lasts from 60 to 120. */
const BASE = 1_000_800;

/**
 * Calls $test with a monitor that is checked every 5 minutes, a channel and a window. $run(minute, isOk) checks
 * it like the cron job and $sent() lists the messages, such as "monitor.down 0".
 */
$with = static fn (callable $test, array $more = []) => withMigratedDb(static function (Db $db) use ($test, $more): void {
    [$monitors, $incidents] = [new MonitorRepo($db), new IncidentRepo($db)];
    $notifier = new Notifier($monitors, $incidents, new OutboxRepo($db), testMaintenance($db));
    $lifecycle = new MonitorLifecycle($db, $monitors, $incidents, testMaintenance($db), $notifier->notify(...));
    $isHeartbeat = isset($more['settings']['grace_seconds']);
    $id = $monitors->create($isHeartbeat ? 'heartbeat' : 'http', [
        'name' => 'Shop', 'target' => 'https://example.org/', 'interval_seconds' => 300, 'timeout_seconds' => 5,
        'confirm_failures' => 2, 'reminder_seconds' => 1_800, 'settings' => [], ...$more,
    ], 0, 0, $isHeartbeat ? str_repeat('a', 32) : null);
    addTestChannel($db, [$id]);
    addTestWindow($db, $id, BASE + 60 * 60, BASE + 120 * 60);
    $channel = new RecordingChannel();
    $dispatcher = testDispatcher($db, $channel);
    $finish = static function (float $minute) use ($notifier, $dispatcher): void {
        $now = BASE + (int) ($minute * 60);
        $notifier->remind($now);
        $dispatcher->run($now, static fn (): float => 50.0);
    };
    $run = static function (float $minute, bool $isOk = false, ?int $expiresAt = null) use ($monitors, $lifecycle, $id, $finish): void {
        $now = BASE + (int) ($minute * 60);
        $lifecycle->record($monitors->find($id), new CheckResult($isOk, error: $isOk ? null : 'dns', expiresAt: $expiresAt), $now, $now);
        $finish($minute);
    };
    $sent = static fn (): array => array_map(
        static fn (array $row): string => "{$row['event']} {$row['sequence']}",
        $db->all("SELECT event, sequence FROM outbox WHERE status = 'sent' ORDER BY id"),
    );
    $test($run, $sent, $db, (object) compact('monitors', 'lifecycle', 'channel', 'finish', 'id'));
});
$incidents = static fn (Db $db): array => array_map(
    static fn (array $row): array => [($row['started_at'] - BASE) / 60, $row['ended_at'] === null ? null : ($row['ended_at'] - BASE) / 60],
    $db->all('SELECT started_at, ended_at FROM incidents ORDER BY id'),
);
$next = static fn (object $all): float|int => ($all->monitors->find($all->id)['next_check_at'] - BASE) / 60;

return [
    'an outage within the window leaves no trace but its results' => fn () => $with(function ($run, $sent, Db $db) use ($incidents): void {
        $statistics = new Statistics($db, new StatsRepo($db), new SettingsRepo($db));
        $uptime = static fn (): ?float => ($statistics->totals(1, BASE + 180 * 60)[1] ?? null)?->uptime();
        $page = $db->insert('status_pages', ['slug' => 's', 'title' => 'S', 'locale' => 'en', 'timezone' => 'UTC', 'created_at' => 1]);
        $db->insert('status_page_monitors', ['status_page_id' => $page, 'monitor_id' => 1, 'public_name' => 'P', 'position' => 0]);
        $days = static fn (): array => $statistics->daysOfPage($page, 2, BASE + 180 * 60);
        $run(50, true);
        $run(55, true);
        $before = [$uptime(), $days()];
        foreach (range(60, 115, 5) as $minute) {
            $run($minute);
        }
        assertSame([[], [], 0], [$sent(), $incidents($db), $db->value('SELECT COUNT(*) FROM outbox')]);
        assertSame(true, $before == [$uptime(), $days()]);
        assertSame(12, $db->value('SELECT COUNT(*) FROM checks WHERE in_maintenance = 1 AND is_ok = 0'), 'checks go on');
        $run(120, true);
        assertSame([100.0, []], [$uptime(), $sent()]);
        assertSame([[0 => 3]], array_map(fn (array $totals): array => [array_sum(array_column($totals, 'checks'))], array_values($days())));

        // The same once the hours are summed up, and an hour without any other result has no sum at all.
        $before = [$uptime(), $days()];
        $statistics->maintain(BASE + 180 * 60 + 90, static fn (): float => 60.0);
        assertSame(true, $before == [$uptime(), $days()]);
        assertSame([0, 120], array_map(
            static fn (array $row): int => intdiv($row['hour_start'] - BASE, 60),
            $db->all('SELECT hour_start FROM stats_hourly ORDER BY hour_start'),
        ));
    }),

    'response times leave out maintenance, and the last 24 hours show it' => fn () => $with(function ($run, $sent, Db $db): void {
        foreach ([[50, 0, 100], [59, 1, 900], [70, 1, 900]] as [$minute, $isMaintenance, $ms]) {
            $db->insert('checks', ['monitor_id' => 1, 'checked_at' => BASE + $minute * 60, 'is_ok' => 1, 'response_ms' => $ms, 'in_maintenance' => $isMaintenance]);
        }
        $statistics = new Statistics($db, new StatsRepo($db), new SettingsRepo($db));
        assertSame([100], array_values(array_filter($statistics->responseTimes(1, 1, BASE + 90 * 60)['values'])));
        assertSame(100, $statistics->totals(1, BASE + 90 * 60)[1]->averageMs());
        assertSame(['up', 'maintenance'], array_values($statistics->history(BASE + 90 * 60)[1]), 'maintenance only where there is nothing else');
    }),

    'an outage that goes on is reported after the window, once and from there' => fn () => $with(function ($run, $sent, Db $db, object $all) use ($incidents, $next): void {
        $run(55, true);
        foreach ([60, 90, 118] as $minute) {
            $run($minute);
        }
        assertSame(120, $next($all), 'checked as soon as the window is over');
        $run(120);
        assertSame([[], [], 121], [$sent(), $incidents($db), $next($all)]);
        $run(121);
        $run(126);
        assertSame([['monitor.down 0'], [[120, null]]], [$sent(), $incidents($db)]);
    }),

    'a long interval does not delay the first check after the window' => fn () => $with(function ($run, $sent, Db $db, object $all) use ($next): void {
        $run(90);
        assertSame(120, $next($all));
        $run(119.9);
        assertSame(120.9, $next($all), 'not twice within a minute');
        $run(200, true);
        assertSame(200 + 1440, $next($all));
    }, ['interval_seconds' => 86_400]),

    'a failure just before the window does not count after it' => fn () => $with(function ($run, $sent, Db $db, object $all) use ($incidents): void {
        $run(50, true);
        $run(59);
        $run(60);
        $run(120);
        assertSame([[], 1], [$sent(), $all->monitors->find($all->id)['consecutive_failures']]);
        $run(121);
        assertSame([['monitor.down 0'], [[120, null]]], [$sent(), $incidents($db)]);
    }),

    'a check that is only partly within the window belongs to it' => fn () => $with(function ($run, $sent, Db $db, object $all): void {
        $record = static fn (int $start, int $end) => $all->lifecycle->record($all->monitors->find($all->id), new CheckResult(false, error: 'timeout'), BASE + $end, BASE + $start);
        foreach ([[3_570, 3_599], [3_590, 3_600], [7_199, 7_210], [7_200, 7_210]] as [$start, $end]) {
            $record($start, $end);
        }
        assertSame([0, 1, 1, 0], array_column($db->all('SELECT in_maintenance FROM checks ORDER BY id'), 'in_maintenance'));
    }),

    'an earlier outage stays open, without reminders during the window' => fn () => $with(function ($run, $sent, Db $db) use ($incidents): void {
        foreach (range(10, 150, 5) as $minute) {
            $run($minute);
        }
        // Down since 10, so reminders are due at 40, 70, 100, 130.
        assertSame([['monitor.down 0', 'monitor.reminder 30', 'monitor.reminder 90', 'monitor.reminder 120'], [[10, null]]], [$sent(), $incidents($db)]);
        assertSame(1, $db->value("SELECT COUNT(*) FROM outbox WHERE sequence = 90 AND sent_at = " . (BASE + 120 * 60)), 'only one, right after the window');
    }),

    'the end of an earlier outage is reported at once, and a new one within the window is not' => fn () => $with(function ($run, $sent, Db $db) use ($incidents): void {
        $run(50);
        $run(51);
        $run(80, true);
        $run(85);
        $run(90);
        $run(95, true);
        assertSame([['monitor.down 0', 'monitor.up 0'], [[50, 80]]], [$sent(), $incidents($db)]);
    }),

    'reminders that wait when the window begins are dropped' => fn () => $with(function ($run, $sent, Db $db, object $all): void {
        $run(5);
        $run(6);
        $all->channel->error = new ChannelException('timeout');
        $run(35);
        assertSame(1, $db->value("SELECT COUNT(*) FROM outbox WHERE event = 'monitor.reminder' AND status = 'pending'"));
        $all->channel->error = null;
        $run(65);
        assertSame([['monitor.down 0'], 1], [$sent(), $db->value('SELECT COUNT(*) FROM outbox')]);
    }),

    'an alarm from just before the window goes out during it' => fn () => $with(function ($run, $sent, Db $db, object $all): void {
        $run(50);
        $all->channel->error = new ChannelException('timeout');
        $run(59);
        assertSame([], $sent());
        $all->channel->error = null;
        $run(65);
        assertSame(['monitor.down 0'], $sent());
    }),

    'a certificate that ends soon is reported after the window' => fn () => $with(function ($run, $sent, Db $db, object $all): void {
        $expiresAt = BASE + 5 * 86_400;
        $run(70, true, $expiresAt);
        assertSame([[], $expiresAt, null], [$sent(), $all->monitors->find($all->id)['expires_at'], $all->monitors->find($all->id)['warned_expires_at']]);
        $run(120, true, $expiresAt);
        $run(125, true, $expiresAt);
        assertSame(['monitor.expiring 0'], $sent());
    }, ['settings' => ['warn_days' => 14]]),

    'the first success within a window ends the wait for the first check' => fn () => $with(function ($run, $sent, Db $db, object $all): void {
        $run(60);
        assertSame('pending', $all->monitors->find($all->id)['state']);
        $run(65, true);
        assertSame('up', $all->monitors->find($all->id)['state']);
    }),

    'deleting a window later does not change what was recorded' => fn () => $with(function ($run, $sent, Db $db): void {
        $run(55, true);
        $run(70);
        $db->run('DELETE FROM maintenance_windows');
        assertSame(100.0, new Statistics($db, new StatsRepo($db), new SettingsRepo($db))->totals(1, BASE + 80 * 60)[1]->uptime());
        addTestWindow($db, 1, BASE + 50 * 60, BASE + 56 * 60);
        assertSame(1, $db->value('SELECT COUNT(*) FROM checks WHERE in_maintenance = 0'));
    }),

    'a call that is missing because of the window is excused, the next one is not' => fn () => $with(function ($run, $sent, Db $db, object $all) use ($next): void {
        $heartbeats = new Heartbeats($all->monitors, $all->lifecycle);
        $heartbeats->ping(str_repeat('a', 32), BASE + 58 * 60);
        // Expected at 63, one minute of grace.
        foreach ([64, 65, 90, 119] as $minute) {
            $heartbeats->findMissing(BASE + $minute * 60);
        }
        assertSame(['up', 126, 1], [$all->monitors->find($all->id)['state'], $next($all), $db->value('SELECT COUNT(*) FROM checks')]);
        $heartbeats->findMissing(BASE + 126 * 60);
        ($all->finish)(126);
        assertSame([], $sent());
        $heartbeats->findMissing(BASE + 126 * 60 + 1);
        ($all->finish)(127);
        assertSame(['monitor.down 0'], $sent());
    }, ['settings' => ['grace_seconds' => 60], 'confirm_failures' => 1]),

    'only the time from the expected call on matters for a heartbeat' => fn () => $with(function ($run, $sent, Db $db, object $all) use ($next): void {
        $heartbeats = new Heartbeats($all->monitors, $all->lifecycle);
        $token = str_repeat('a', 32);
        // Expected at 119, late until 120, looked at after the window.
        $heartbeats->ping($token, BASE + 114 * 60);
        $heartbeats->findMissing(BASE + 121 * 60);
        assertSame(126, $next($all));
        // Expected at 125: the window is over.
        $heartbeats->ping($token, BASE + 120 * 60);
        $heartbeats->findMissing(BASE + 127 * 60);
        assertSame('down', $all->monitors->find($all->id)['state']);
        assertSame([1, 0, 0], array_column($db->all('SELECT in_maintenance FROM checks ORDER BY id'), 'in_maintenance'));
    }, ['settings' => ['grace_seconds' => 60], 'confirm_failures' => 1]),

    'a heartbeat that was missing before stays down, but does not count' => fn () => $with(function ($run, $sent, Db $db, object $all): void {
        $heartbeats = new Heartbeats($all->monitors, $all->lifecycle);
        $heartbeats->ping(str_repeat('a', 32), BASE + 45 * 60);
        $heartbeats->findMissing(BASE + 52 * 60);
        $heartbeats->findMissing(BASE + 70 * 60);
        assertSame('down', $all->monitors->find($all->id)['state']);
        assertSame([0, 0, 1], array_column($db->all('SELECT in_maintenance FROM checks ORDER BY id'), 'in_maintenance'));
    }, ['settings' => ['grace_seconds' => 60], 'confirm_failures' => 1]),
];
