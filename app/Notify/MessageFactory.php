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
        MonitorEvent::EXPIRING => 'expiring',
    ];
    /** What a text may contain, each with a colon in front. */
    public const array PLACEHOLDERS = ['monitor', 'target', 'state', 'error', 'start', 'time', 'duration', 'expires', 'url'];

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
        // Missing in messages from before the update that introduced it.
        $expiresAt = $entry['payload']['expires_at'] ?? null;

        return inLanguage($channel['locale'], $channel['timezone'], function () use (
            $channel,
            $entry,
            $monitor,
            $incident,
            $occurredAt,
            $expiresAt,
        ): Message {
            $url = $this->link("/monitors/{$monitor['id']}");
            $values = [
                'monitor' => $monitor['name'],
                // A monitor that waits for calls has no target.
                'target' => $monitor['target'] !== '' ? $monitor['target'] : t('monitors.type.heartbeat'),
                'state' => t(Message::isAboutOutage($entry['event']) ? 'monitors.state.down' : 'monitors.state.up'),
                'url' => $url ?? '',
                'time' => formatTime($occurredAt),
                'expires' => $expiresAt === null ? '' : formatTime($expiresAt),
                ...self::outageValues($incident, $occurredAt),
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
                $expiresAt,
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

    /**
     * @param array<string, mixed>|null $incident
     * @return array{start: string, duration: string, error: string} empty for messages that are not about an outage
     */
    private static function outageValues(?array $incident, int $occurredAt): array
    {
        if ($incident === null) {
            return ['start' => '', 'duration' => '', 'error' => ''];
        }
        $cause = t("check.error.{$incident['cause']}");

        return [
            'start' => formatTime($incident['started_at']),
            'duration' => formatDuration(max(0, $occurredAt - $incident['started_at'])),
            'error' => $incident['detail'] === null ? $cause : "{$cause} ({$incident['detail']})",
        ];
    }

    private function link(string $path): ?string
    {
        $baseUrl = $this->settings->get(self::BASE_URL);

        return $baseUrl === null ? null : $baseUrl . relativeUrl($path);
    }
}
