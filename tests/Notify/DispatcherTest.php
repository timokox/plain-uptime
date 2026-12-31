<?php

declare(strict_types=1);

use App\Checks\CheckResult;
use App\Checks\MonitorLifecycle;
use App\Core\Db;
use App\Notify\ChannelException;
use App\Notify\Notifier;
use App\Repos\ChannelRepo;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;
use App\Repos\SettingsRepo;

$lots = static fn (): float => 50.0;
/** Calls $test with a monitor and $check(time, error), which records a result. One failure is enough for "down". */
$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test): void {
    [$monitors, $incidents] = [new MonitorRepo($db), new IncidentRepo($db)];
    $lifecycle = new MonitorLifecycle($db, $monitors, $incidents, testMaintenance($db), (new Notifier($monitors, $incidents, new OutboxRepo($db), testMaintenance($db)))->notify(...));
    $create = static fn (string $name): int => $monitors->create(MonitorRepo::TYPE_HTTP, [
        'name' => $name, 'target' => 'https://example.org/', 'interval_seconds' => 60,
        'timeout_seconds' => 5, 'confirm_failures' => 1, 'reminder_seconds' => null, 'settings' => [],
    ], 0, 0);
    $check = static fn (int $id, int $at, ?string $error = null) => $lifecycle->record(
        $monitors->find($id), new CheckResult($error === null, error: $error), $at, $at,
    );
    $test($db, new RecordingChannel(), $create, $check);
});
$events = static fn (RecordingChannel $channel): array => array_map(static fn ($message): string => $message->event, $channel->sent);
$statuses = static fn (Db $db): array => array_column($db->all('SELECT status FROM outbox ORDER BY id'), 'status');

return [
    'outage and recovery send exactly one message per channel' => fn () => $with(function (Db $db, $channel, $create, $check) use ($lots, $events): void {
        $id = $create('Shop');
        addTestChannel($db, [$id]);
        addTestChannel($db, [$id]);
        addTestChannel($db, [$id], isEnabled: false);
        addTestChannel($db, []);
        $dispatcher = testDispatcher($db, $channel);
        foreach ([[100, 'dns'], [160, 'dns'], [220, null], [280, null]] as [$at, $error]) {
            $check($id, $at, $error);
            $dispatcher->run($at, $lots);
        }
        assertSame(['monitor.down', 'monitor.down', 'monitor.up', 'monitor.up'], $events($channel));
    }),

    'a message has the language and time zone of the channel, and a link once the address is known' => fn () => $with(
        function (Db $db, $channel, $create, $check) use ($lots): void {
            $id = $create('Shop');
            addTestChannel($db, [$id]);
            $check($id, 1_782_900_000, 'dns');
            (new MonitorRepo($db))->update($id, [
                'name' => 'Renamed', 'target' => 'https://example.org/', 'interval_seconds' => 60,
                'timeout_seconds' => 5, 'confirm_failures' => 1, 'reminder_seconds' => null, 'settings' => [],
            ], 0);
            (new SettingsRepo($db))->set('base_url', 'https://status.example.org/sub');
            testDispatcher($db, $channel)->run(1_782_900_000, $lots);
            $message = $channel->sent[0];
            assertSame('Down: Shop', $message->subject);
            assertTrue(str_contains($message->text, 'Since: 1 Jul 2026, 12:00'), $message->text);
            assertSame("https://status.example.org/sub/index.php?r=/monitors/{$id}", $message->url);
            assertSame('Ausfälle', t('incidents.title'), 'language of the user');
        },
    ),

    'a failed message is repeated with growing delays and then given up' => fn () => $with(
        function (Db $db, $channel, $create, $check) use ($lots, $statuses): void {
            $id = $create('Shop');
            $channelId = addTestChannel($db, [$id]);
            $dispatcher = testDispatcher($db, $channel);
            $channel->error = new ChannelException('status', 'HTTP 500 for secret-key');
            $check($id, 1_000, 'dns');
            $attempts = [];
            for ($at = 1_000; $at <= 9_000; $at += 60) {
                $before = $channel->attempts;
                $dispatcher->run($at, $lots);
                if ($channel->attempts > $before) {
                    $attempts[] = $at - 1_000;
                }
            }
            assertSame([0, 60, 360, 1_260, 4_860], $attempts);
            assertSame(['failed'], $statuses($db));
            assertSame(['status', 'HTTP 500 for ***'], array_values($db->one('SELECT error, error_detail FROM outbox')));
            assertSame('status', (new ChannelRepo($db))->find($channelId)['error']);

            $channel->error = null;
            $outbox = new OutboxRepo($db);
            assertSame(true, $outbox->retry($outbox->withErrors(5)[0]['id'], 9_100));
            $dispatcher->run(9_100, $lots);
            assertSame(['sent'], $statuses($db));
            assertSame([null, 9_100], [(new ChannelRepo($db))->find($channelId)['error'], (new ChannelRepo($db))->find($channelId)['last_success_at']]);
        },
    ),

    'a recovery never overtakes the message about its outage' => fn () => $with(
        function (Db $db, $channel, $create, $check) use ($lots, $events): void {
            $id = $create('Shop');
            addTestChannel($db, [$id]);
            $dispatcher = testDispatcher($db, $channel);
            $channel->error = new ChannelException('timeout');
            $check($id, 1_000, 'dns');
            $dispatcher->run(1_000, $lots);
            $channel->error = null;
            $check($id, 1_020);
            $dispatcher->run(1_020, $lots);
            assertSame([], $events($channel));
            $dispatcher->run(1_060, $lots);
            assertSame(['monitor.down', 'monitor.up'], $events($channel));
        },
    ),

    'a channel that fails is tried once per run and does not stop the others' => fn () => $with(
        function (Db $db, $channel, $create, $check) use ($lots, $statuses): void {
            [$shop, $blog] = [$create('Shop'), $create('Blog')];
            $broken = addTestChannel($db, [$shop, $blog]);
            addTestChannel($db, [$shop, $blog]);
            $db->run("UPDATE notification_channels SET settings_enc = 'x' WHERE id = :id", ['id' => $broken]);
            $check($shop, 10, 'dns');
            $check($blog, 10, 'dns');
            testDispatcher($db, $channel)->run(10, $lots);
            assertSame(2, count($channel->sent));
            assertSame(1, $db->value('SELECT SUM(attempts) FROM outbox WHERE channel_id = :id', ['id' => $broken]));
        },
    ),

    'without time nothing is tried, and the next run keeps some free' => fn () => $with(function (Db $db, $channel, $create, $check): void {
        $id = $create('Shop');
        addTestChannel($db, [$id]);
        $dispatcher = testDispatcher($db, $channel);
        assertSame(0, $dispatcher->reserve(10, 50));
        $check($id, 10, 'dns');
        $dispatcher->run(10, fn (): float => 2.5);
        assertSame(0, $db->value('SELECT attempts FROM outbox'));
        assertSame([12, 10], [$dispatcher->reserve(70, 50), $dispatcher->reserve(70, 20)]);
    }),

    'a partly delivered message is not sent again' => fn () => $with(function (Db $db, $channel, $create, $check) use ($lots, $statuses): void {
        $id = $create('Shop');
        $channelId = addTestChannel($db, [$id]);
        $channel->error = new ChannelException('mail_rejected', 'b@example.org', isPartlySent: true);
        $check($id, 10, 'dns');
        testDispatcher($db, $channel)->run(10, $lots);
        assertSame([['sent'], 'mail_rejected'], [$statuses($db), (new ChannelRepo($db))->find($channelId)['error']]);
    }),

    'an attempt that crashed counts, and the last one ends as failed' => fn () => $with(
        function (Db $db, $channel, $create, $check) use ($lots, $statuses): void {
            $id = $create('Shop');
            addTestChannel($db, [$id]);
            $check($id, 10, 'dns');
            $db->run('UPDATE outbox SET attempts = 5, next_attempt_at = 20');
            testDispatcher($db, $channel)->run(30, $lots);
            assertSame([['failed'], 0], [$statuses($db), $channel->attempts]);
        },
    ),

    'switching a channel off drops waiting messages, and old ones are deleted' => fn () => $with(
        function (Db $db, $channel, $create, $check) use ($lots): void {
            $id = $create('Shop');
            $channelId = addTestChannel($db, [$id]);
            $check($id, 10, 'dns');
            $values = array_intersect_key((new ChannelRepo($db))->find($channelId), array_flip(['name', 'settings_enc', 'locale', 'timezone', 'is_default']));
            (new ChannelRepo($db))->update($channelId, [...$values, 'is_enabled' => 0], [$id]);
            assertSame(0, $db->value('SELECT COUNT(*) FROM outbox'));

            (new ChannelRepo($db))->update($channelId, [...$values, 'is_enabled' => 1], [$id]);
            $check($id, 20);
            $dispatcher = testDispatcher($db, $channel);
            $dispatcher->run(20, $lots);
            assertSame(1, $db->value('SELECT COUNT(*) FROM outbox'));
            $dispatcher->run(20 + 31 * 86_400, $lots);
            assertSame(0, $db->value('SELECT COUNT(*) FROM outbox'));
        },
    ),
];
