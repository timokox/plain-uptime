<?php

declare(strict_types=1);

use App\Checks\CheckResult;
use App\Checks\MonitorLifecycle;
use App\Core\Db;
use App\Notify\ChannelException;
use App\Notify\Notifier;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;

const OUTAGE_AT = 1_000_000;

/**
 * Calls $test with a monitor that fails at OUTAGE_AT. $run(minutes, isOk) checks it and then does what the
 * cron job does. $sent() lists the messages with their sequence, such as "monitor.reminder 60".
 */
$with = static fn (callable $test, ?int $reminderSeconds = 3_600) => withMigratedDb(
    static function (Db $db) use ($test, $reminderSeconds): void {
        [$monitors, $incidents] = [new MonitorRepo($db), new IncidentRepo($db)];
        $notifier = new Notifier($monitors, $incidents, new OutboxRepo($db), testMaintenance($db));
        $lifecycle = new MonitorLifecycle($db, $monitors, $incidents, testMaintenance($db), $notifier->notify(...));
        $id = $monitors->create(MonitorRepo::TYPE_HTTP, [
            'name' => 'Shop', 'target' => 'https://example.org/', 'interval_seconds' => 60, 'timeout_seconds' => 5,
            'confirm_failures' => 1, 'reminder_seconds' => $reminderSeconds, 'settings' => [],
        ], 0, 0);
        addTestChannel($db, [$id]);
        $channel = new RecordingChannel();
        $dispatcher = testDispatcher($db, $channel);
        $run = static function (float $minutes, bool $isOk = false) use ($monitors, $lifecycle, $notifier, $dispatcher, $id): void {
            $now = OUTAGE_AT + (int) ($minutes * 60);
            $lifecycle->record($monitors->find($id), new CheckResult($isOk, error: $isOk ? null : 'dns'), $now, $now);
            $notifier->remind($now);
            $dispatcher->run($now, static fn (): float => 50.0);
        };
        $sent = static fn (): array => array_map(
            static fn (array $row): string => "{$row['event']} {$row['sequence']}",
            $db->all("SELECT event, sequence FROM outbox WHERE status = 'sent' ORDER BY id"),
        );
        $test($run, $sent, $channel, $db, $lifecycle);
    },
);
$setInterval = static fn (Db $db, int $seconds) => $db->run('UPDATE monitors SET reminder_seconds = :seconds', ['seconds' => $seconds]);

return [
    'a lasting outage is repeated once per interval until it ends' => fn () => $with(function ($run, $sent, $channel): void {
        foreach (range(0, 130) as $minute) {
            $run($minute);
        }
        $run(131, true);
        $run(200, true);
        assertSame(['monitor.down 0', 'monitor.reminder 60', 'monitor.reminder 120', 'monitor.up 0'], $sent());
        assertSame('Still down: Shop', $channel->sent[1]->subject);
        assertTrue(str_contains($channel->sent[1]->text, 'Duration so far: 1 h'), $channel->sent[1]->text);
    }),

    'without an interval there are no reminders' => fn () => $with(function ($run, $sent): void {
        $run(0);
        $run(3_000);
        assertSame(['monitor.down 0'], $sent());
    }, null),

    'after a gap only one reminder follows' => fn () => $with(function ($run, $sent): void {
        array_map($run, [0, 310, 311]);
        assertSame(['monitor.down 0', 'monitor.reminder 300'], $sent());
    }),

    'a changed interval neither repeats nor blocks a reminder' => fn () => $with(function ($run, $sent, $channel, Db $db) use ($setInterval): void {
        array_map($run, [0, 60, 120]);
        $setInterval($db, 1_800);
        array_map($run, [121, 150]);
        $setInterval($db, 10_800);
        array_map($run, [151, 179, 180]);
        assertSame(
            ['monitor.down 0', 'monitor.reminder 60', 'monitor.reminder 120', 'monitor.reminder 150', 'monitor.reminder 180'],
            $sent(),
        );
    }),

    'no reminder is added while an older message waits, nor right after it was sent' => fn () => $with(
        function ($run, $sent, $channel, Db $db) use ($setInterval): void {
            $setInterval($db, 900);
            $channel->error = new ChannelException('timeout');
            array_map($run, [0, 1, 6, 16]);
            assertSame(1, $db->value('SELECT COUNT(*) FROM outbox'));
            $channel->error = null;
            // The alarm gets through on its last delay, long after the first reminder was due.
            array_map($run, [21, 22, 29]);
            assertSame(['monitor.down 0'], $sent());
            $run(30);
            assertSame(['monitor.down 0', 'monitor.reminder 30'], $sent());
        },
    ),

    'a failed reminder is no longer offered once the outage is over' => fn () => $with(function ($run, $sent, $channel, Db $db): void {
        $run(0);
        $channel->error = new ChannelException('timeout');
        $run(60);
        $db->run("UPDATE outbox SET status = 'failed' WHERE event = 'monitor.reminder'");
        $channel->error = null;
        $run(61);
        assertSame(1, count((new OutboxRepo($db))->withErrors(5)));
        $run(62, true);
        assertSame([], (new OutboxRepo($db))->withErrors(5));
        assertSame(['monitor.down 0', 'monitor.up 0'], $sent());
    }),

    'a waiting reminder disappears when the outage ends, however it ends' => function () use ($with): void {
        foreach (['recovered', 'paused'] as $end) {
            $with(function ($run, $sent, $channel, Db $db, MonitorLifecycle $lifecycle) use ($end): void {
                $run(0);
                $channel->error = new ChannelException('timeout');
                $run(60);
                assertSame(1, $db->value("SELECT COUNT(*) FROM outbox WHERE status = 'pending'"));
                $channel->error = null;
                if ($end === 'paused') {
                    $lifecycle->pause(1, OUTAGE_AT + 3_610);
                }
                $run(60.5, true);
                assertSame($end === 'paused' ? ['monitor.down 0'] : ['monitor.down 0', 'monitor.up 0'], $sent());
                assertSame(0, $db->value("SELECT COUNT(*) FROM outbox WHERE status = 'pending'"));
            });
        }
    },
];
