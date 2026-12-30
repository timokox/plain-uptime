<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\MonitorEvent;
use App\Repos\SettingsRepo;

/** Writes messages in the language and time zone of a channel. */
final readonly class MessageFactory
{
    /** Address of the installation. The cron job cannot know it, and the Host header of a visitor is not reliable. */
    public const string BASE_URL = 'base_url';

    private const array TEXT_KEYS = [
        MonitorEvent::DOWN => 'notify.down',
        MonitorEvent::UP => 'notify.up',
        MonitorEvent::REMINDER => 'notify.reminder',
    ];

    public function __construct(private SettingsRepo $settings)
    {
    }

    /**
     * @param array<string, mixed> $channel see ChannelRepo
     * @param array<string, mixed> $entry see OutboxRepo::nextDue()
     */
    public function fromEntry(array $channel, array $entry): Message
    {
        ['monitor' => $monitor, 'incident' => $incident, 'occurred_at' => $occurredAt] = $entry['payload'];

        return inLanguage($channel['locale'], $channel['timezone'], function () use (
            $entry,
            $monitor,
            $incident,
            $occurredAt,
        ): Message {
            $cause = t("check.error.{$incident['cause']}");
            $values = [
                'monitor' => $monitor['name'],
                'target' => $monitor['target'],
                'start' => formatTime($incident['started_at']),
                'time' => formatTime($occurredAt),
                'duration' => formatDuration(max(0, $occurredAt - $incident['started_at'])),
                'error' => $incident['detail'] === null ? $cause : "{$cause} ({$incident['detail']})",
            ];
            $key = self::TEXT_KEYS[$entry['event']];

            return new Message(
                $entry['event'],
                t("{$key}.subject", $values),
                t("{$key}.body", $values),
                $occurredAt,
                $this->link("/monitors/{$monitor['id']}"),
                $entry['id'],
                $monitor,
                $incident,
            );
        });
    }

    /** @param array<string, mixed> $channel */
    public function test(array $channel, int $now): Message
    {
        return inLanguage($channel['locale'], $channel['timezone'], fn (): Message => new Message(
            Message::TEST,
            t('notify.test.subject'),
            t('notify.test.body', ['channel' => $channel['name'], 'time' => formatTime($now)]),
            $now,
            $this->link("/channels/{$channel['id']}"),
        ));
    }

    private function link(string $path): ?string
    {
        $baseUrl = $this->settings->get(self::BASE_URL);

        return $baseUrl === null ? null : $baseUrl . relativeUrl($path);
    }
}
