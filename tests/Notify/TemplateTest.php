<?php

declare(strict_types=1);

use App\Checks\CheckResult;
use App\Checks\MonitorLifecycle;
use App\Core\Db;
use App\Notify\Message;
use App\Notify\MessageFactory;
use App\Notify\Notifier;
use App\Notify\TemplateForm;
use App\Repos\ChannelRepo;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;
use App\Repos\SettingsRepo;

/** A message about an outage of one hour, written with the given templates. */
$write = static function (array $templates, string $event = 'monitor.down', array $incident = [], bool $hasUrl = true): Message {
    $message = null;
    withMigratedDb(static function (Db $db) use ($templates, $event, $incident, $hasUrl, &$message): void {
        if ($hasUrl) {
            (new SettingsRepo($db))->set('base_url', 'https://s.example');
        }
        $message = (new MessageFactory(new SettingsRepo($db)))->fromEntry(
            ['locale' => 'en', 'timezone' => 'UTC', 'templates' => $templates],
            ['id' => 1, 'event' => $event, 'payload' => [
                'occurred_at' => 1_782_903_600,
                'monitor' => ['id' => 7, 'name' => 'Shop :url', 'target' => 'https://example.org/'],
                'incident' => [...['id' => 1, 'started_at' => 1_782_900_000, 'ended_at' => null, 'cause' => 'dns', 'detail' => null], ...$incident],
            ]],
        );
    });
    return $message;
};

return [
    'every placeholder is replaced, and nothing inside an inserted value' => function () use ($write): void {
        $body = implode('|', array_map(static fn (string $name): string => ":{$name}", MessageFactory::PLACEHOLDERS));
        $message = $write(['down' => ['subject' => ':state: :monitor', 'body' => $body . '|:unknown']]);
        assertSame('Down: Shop :url', $message->subject);
        assertSame(
            'Shop :url|https://example.org/|Down|The host name was not found.|1 Jul 2026, 10:00|1 Jul 2026, 11:00|1 h|'
                . '|https://s.example/index.php?r=/monitors/7|:unknown',
            $message->text,
        );
        assertSame($message->text, $message->textWithLink());
        assertSame('Up', $write(['up' => ['subject' => ':state']], 'monitor.up')->subject);
        assertSame('[]', $write(['down' => ['body' => '[:url]']], hasUrl: false)->text);
    },

    'the warning about a certificate has its end and nothing about an outage' => fn () => withMigratedDb(function (Db $db): void {
        $monitors = new MonitorRepo($db);
        $id = $monitors->create('tls', [
            'name' => 'Shop', 'target' => 'example.org:443', 'interval_seconds' => 60, 'timeout_seconds' => 5,
            'confirm_failures' => 1, 'reminder_seconds' => 900, 'settings' => ['warn_days' => 14],
        ], 0, 0);
        addTestChannel($db, [$id]);
        $notifier = new Notifier($monitors, new IncidentRepo($db), new OutboxRepo($db), testMaintenance($db));
        $lifecycle = new MonitorLifecycle($db, $monitors, new IncidentRepo($db), testMaintenance($db), $notifier->notify(...));
        $channel = new RecordingChannel();
        $now = 1_782_900_000;
        foreach ([$now, $now + 60] as $time) {
            $lifecycle->record($monitors->find($id), new CheckResult(true, expiresAt: $now + 86_400), $time, $time);
            $notifier->remind($time);
            testDispatcher($db, $channel)->run($time, static fn (): float => 50.0);
        }
        assertSame(1, count($channel->sent));
        $message = $channel->sent[0];
        assertSame(['monitor.expiring', 'Certificate expires soon: Shop', null, $now + 86_400, false, 'ef6c00'], [
            $message->event, $message->subject, $message->incident, $message->expiresAt, $message->isOutage(), $message->colour(),
        ]);
        assertSame("The TLS certificate of Shop expires soon.\n\nAddress: example.org:443\nValid until: 2 Jul 2026, 12:00", $message->text);

        // An operator's own text may name things that only an outage has.
        $entry = ['id' => 1, 'event' => 'monitor.expiring', 'payload' => [
            'occurred_at' => $now, 'monitor' => ['id' => 1, 'name' => 'Shop', 'target' => 'x'], 'incident' => null, 'expires_at' => $now,
        ]];
        $own = ['locale' => 'en', 'timezone' => 'UTC', 'templates' => ['expiring' => ['body' => ':state[:error:start:duration]']]];
        assertSame('Up[]', (new MessageFactory(new SettingsRepo($db)))->fromEntry($own, $entry)->text);
    }),

    'missing parts use the standard text, and events are independent' => function () use ($write): void {
        $message = $write(['down' => ['subject' => 'Own']]);
        assertSame('Own', $message->subject);
        assertTrue(str_starts_with($message->text, 'Shop :url is down.'));
        assertSame('Still down: Shop :url', $write(['down' => ['subject' => 'Own']], 'monitor.reminder')->subject);
    },

    'a subject never has more than one line' => function () use ($write): void {
        assertSame(
            'A The host name was not found. (x y)',
            $write(['down' => ['subject' => 'A :error']], incident: ['detail' => "x\r\ny"])->subject,
        );
    },

    'the form leaves out empty texts and refuses damaged ones' => function (): void {
        assertSame(
            ['templates' => ['down' => ['body' => "a\nb"], 'up' => ['subject' => 'x']], 'errors' => []],
            TemplateForm::validate(['down_subject' => ' ', 'down_body' => "a\r\nb\r\n", 'up_subject' => 'x', 'up_body' => ['x']]),
        );
        assertSame(['down_subject', 'down_body', 'reminder_subject', 'up_body'], array_keys(TemplateForm::validate([
            'down_subject' => "a\nb", 'down_body' => "a\0b", 'reminder_subject' => str_repeat('ä', 201), 'up_body' => str_repeat('ä', 2_001),
        ])['errors']));
    },

    'texts are stored and survive a change of the channel' => fn () => withMigratedDb(function (Db $db): void {
        $channels = new ChannelRepo($db);
        $id = addTestChannel($db, []);
        assertSame([], $channels->find($id)['templates']);
        $channels->setTemplates($id, ['down' => ['subject' => 'Ä']]);
        $values = array_intersect_key($channels->find($id), array_flip(['name', 'settings_enc', 'locale', 'timezone', 'is_enabled', 'is_default']));
        $channels->update($id, $values, []);
        assertSame([['down' => ['subject' => 'Ä']]], array_column($channels->all(), 'templates'));
        $channels->setTemplates($id, []);
        assertSame('{}', $db->value('SELECT templates FROM notification_channels'));
    }),
];
