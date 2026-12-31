<?php

declare(strict_types=1);

use App\Checks\Credentials;
use App\Checks\Heartbeats;
use App\Checks\HeartbeatType;
use App\Checks\MonitorEvent;
use App\Checks\MonitorForm;
use App\Checks\MonitorLifecycle;
use App\Core\Db;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;

const TOKEN = '0123456789abcdef0123456789abcdef';
/** The start of an interval of 5 minutes. */
const FIRST_PING = 3_000_000;

$values = [
    'name' => 'Backup', 'target' => '', 'interval_seconds' => 300, 'timeout_seconds' => 1, 'confirm_failures' => 1,
    'reminder_seconds' => null, 'settings' => ['grace_seconds' => 60],
];
/** Calls $test with a monitor that waits for a call every 5 minutes, one minute late at most. */
$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test, $values): void {
    $monitors = new MonitorRepo($db);
    $events = new ArrayObject();
    $lifecycle = new MonitorLifecycle($db, $monitors, new IncidentRepo($db), testMaintenance($db), static function (MonitorEvent $event) use ($events): void {
        $events[] = [$event->type, $event->occurredAt - FIRST_PING];
    });
    $id = $monitors->create('heartbeat', $values, 1, 1, TOKEN);
    $test(new Heartbeats($monitors, $lifecycle), $monitors, $events, $id, $lifecycle, $db);
});
$results = static fn (Db $db): array => array_map(
    static fn (array $row): string => ($row['is_ok'] === 1 ? 'ok ' : "{$row['error']} ") . ($row['checked_at'] - FIRST_PING),
    $db->all('SELECT is_ok, error, checked_at FROM checks ORDER BY id'),
);

return [
    'only the right token counts' => fn () => $with(function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id) use ($values): void {
        $other = $monitors->create('http', $values, 1, 1);
        foreach (['', 'x', strtoupper(TOKEN), TOKEN . "\n", TOKEN . '0', str_repeat('0', 32)] as $token) {
            assertSame(false, $heartbeats->ping($token, FIRST_PING), $token);
        }
        assertSame(true, $heartbeats->ping(TOKEN, FIRST_PING));
        assertSame(['up', FIRST_PING, 'pending'], [$monitors->find($id)['state'], $monitors->find($id)['last_ping_at'], $monitors->find($other)['state']]);
        assertSame([32, false], [strlen(Heartbeats::newToken()), Heartbeats::newToken() === Heartbeats::newToken()]);
    }),

    'nothing happens before the first call, and the runner leaves it alone' => fn () => $with(
        function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id): void {
            $heartbeats->findMissing(FIRST_PING);
            assertSame(['pending', []], [$monitors->find($id)['state'], (array) $events]);
            assertSame([], $monitors->due(PHP_INT_MAX, 10));
        },
    ),

    'a missing call is an outage at once, but not before the tolerance is over' => fn () => $with(
        function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id, $lifecycle, Db $db) use ($results): void {
            $heartbeats->ping(TOKEN, FIRST_PING);
            $heartbeats->findMissing(FIRST_PING + 360);
            assertSame('up', $monitors->find($id)['state']);
            $heartbeats->findMissing(FIRST_PING + 361);
            assertSame(['down', [['monitor.down', 361]]], [$monitors->find($id)['state'], (array) $events]);
            assertSame('heartbeat_missing', $db->value('SELECT cause FROM incidents'));
            $heartbeats->ping(TOKEN, FIRST_PING + 400);
            assertSame(['up', ['monitor.up', 400]], [$monitors->find($id)['state'], $events[1]]);
            assertSame(['ok 0', 'heartbeat_missing 361', 'ok 400'], $results($db));
            assertSame(FIRST_PING + 400, $db->value('SELECT ended_at FROM incidents'));
        },
    ),

    'a lasting outage counts one failure per interval and reports once' => fn () => $with(
        function (Heartbeats $heartbeats, $monitors, $events, $id, $lifecycle, Db $db) use ($results): void {
            $heartbeats->ping(TOKEN, FIRST_PING);
            // Runs every minute, a few seconds early or late.
            foreach (range(1, 20) as $minute) {
                $heartbeats->findMissing(FIRST_PING + $minute * 60 + [2, 9, 0][$minute % 3]);
            }
            assertSame(['ok 0', 'heartbeat_missing 362', 'heartbeat_missing 660', 'heartbeat_missing 969'], $results($db));
            assertSame(1, count($events));
        },
    ),

    'a call during the cron run prevents a false alarm' => fn () => $with(
        function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id, MonitorLifecycle $lifecycle): void {
            $heartbeats->ping(TOKEN, FIRST_PING);
            $now = FIRST_PING + 400;
            assertSame([$id], $monitors->withoutPing($now));
            // The list exists already when the call comes in.
            $heartbeats->ping(TOKEN, $now);
            $lifecycle->recordMissingPing($id, $now);
            assertSame(['up', []], [$monitors->find($id)['state'], (array) $events]);
        },
    ),

    'frequent calls are stored once per interval, but all of them count' => fn () => $with(
        function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id, $lifecycle, Db $db) use ($results): void {
            foreach (range(0, 700, 10) as $second) {
                $heartbeats->ping(TOKEN, FIRST_PING + $second);
            }
            assertSame(['ok 0', 'ok 300', 'ok 600'], $results($db));
            assertSame(FIRST_PING + 700, $monitors->find($id)['last_ping_at']);
            $heartbeats->findMissing(FIRST_PING + 1_060);
            assertSame([], (array) $events);
            $heartbeats->findMissing(FIRST_PING + 1_061);
            assertSame(1, count($events));
        },
    ),

    'a paused monitor accepts calls without waking up, and starts over later' => fn () => $with(
        function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id, MonitorLifecycle $lifecycle, Db $db) use ($results): void {
            $heartbeats->ping(TOKEN, FIRST_PING);
            $lifecycle->pause($id, FIRST_PING + 10);
            assertSame(true, $heartbeats->ping(TOKEN, FIRST_PING + 20));
            $heartbeats->findMissing(FIRST_PING + 9_000);
            assertSame(['paused', ['ok 0']], [$monitors->find($id)['state'], $results($db)]);
            $monitors->resume($id, FIRST_PING + 9_000);
            $heartbeats->findMissing(FIRST_PING + 99_000);
            assertSame(['pending', []], [$monitors->find($id)['state'], (array) $events]);
        },
    ),

    'a change gives the caller a whole new interval' => fn () => $with(
        function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id, MonitorLifecycle $lifecycle) use ($values): void {
            foreach ([60, 3_600] as $interval) {
                $heartbeats->ping(TOKEN, FIRST_PING);
                $lifecycle->update($monitors->find($id), [...$values, 'interval_seconds' => $interval], FIRST_PING + 200);
                $heartbeats->findMissing(FIRST_PING + 200 + $interval + 60);
                assertSame(['up', []], [$monitors->find($id)['state'], (array) $events]);
            }
            assertSame(TOKEN, $monitors->find($id)['heartbeat_token']);
        },
    ),

    'a deleted monitor no longer answers' => fn () => $with(function (Heartbeats $heartbeats, MonitorRepo $monitors, $events, int $id, MonitorLifecycle $lifecycle): void {
        $monitors->delete($id);
        assertSame([false, false], [$heartbeats->ping(TOKEN, 1), $lifecycle->recordPing($id, 1)]);
        $lifecycle->recordMissingPing($id, 1);
    }),

    'the form needs a name and a tolerance, and confirms nothing' => function (): void {
        $form = new MonitorForm(new HeartbeatType());
        $post = ['name' => 'Backup', 'interval' => '3600', 'grace' => '900', 'reminder' => '0', 'confirm_failures' => '7', 'timeout' => '9'];
        $result = $form->validate($post);
        assertSame([[], '', 1, ['grace_seconds' => 900]], [
            $result['errors'], $result['values']['target'], $result['values']['confirm_failures'], $result['values']['settings'],
        ]);
        assertSame('900', $form->fromMonitor([...$result['values'], 'reminder_seconds' => null], new Credentials())['grace']);
        assertSame(['grace'], array_keys($form->validate([...$post, 'grace' => '61'])['errors']));
        assertSame(['name' => 'form.error.required'], $form->validate([...$post, 'name' => ' '])['errors']);
        assertSame(['name' => 'monitors.error.name'], $form->validate([...$post, 'name' => "a\nb"])['errors']);
    },
];
