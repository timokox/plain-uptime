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

    /** Events of a monitor => name of their texts, in the language files below "notify" and in templates. */
    public const array TEXTS = [
        MonitorEvent::DOWN => 'down',
        MonitorEvent::REMINDER => 'reminder',
        MonitorEvent::UP => 'up',
    ];
    /** What a text may contain, each with a colon in front. */
    public const array PLACEHOLDERS = ['monitor', 'target', 'state', 'error', 'start', 'time', 'duration', 'url'];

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
            $channel,
            $entry,
            $monitor,
            $incident,
            $occurredAt,
        ): Message {
            $cause = t("check.error.{$incident['cause']}");
            $url = $this->link("/monitors/{$monitor['id']}");
            $values = [
                'monitor' => $monitor['name'],
                'target' => $monitor['target'],
                'state' => t($entry['event'] === MonitorEvent::UP ? 'monitors.state.up' : 'monitors.state.down'),
                'url' => $url ?? '',
                'start' => formatTime($incident['started_at']),
                'time' => formatTime($occurredAt),
                'duration' => formatDuration(max(0, $occurredAt - $incident['started_at'])),
                'error' => $incident['detail'] === null ? $cause : "{$cause} ({$incident['detail']})",
            ];
            $name = self::TEXTS[$entry['event']];
            $own = $channel['templates'][$name] ?? [];
            $text = static fn (string $part): string => fillIn($own[$part] ?? t("notify.{$name}.{$part}"), $values);

            return new Message(
                $entry['event'],
                // Error texts come from other servers and may have line breaks.
                trim((string) preg_replace('/[\x00-\x20\x7f]+/', ' ', $text('subject'))),
                $text('body'),
                $occurredAt,
                $url,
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
