<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\MonitorEvent;

/** What a channel has to say, before it is put into the format of the channel. */
final readonly class Message
{
    public const string TEST = 'channel.test';

    public function __construct(
        public string $event,
        public string $subject,
        public string $text,
        public int $occurredAt,
        /** Address of the monitor in this application, null when the address of the installation is unknown. */
        public ?string $url = null,
        /** Lets the receiver recognise a message that arrives twice. */
        public ?int $id = null,
        /** @var array<string, mixed>|null see Notifier */
        public ?array $monitor = null,
        /** @var array<string, mixed>|null see Notifier */
        public ?array $incident = null,
        /** End of the certificate, null when the monitor does not look at one. */
        public ?int $expiresAt = null,
    ) {}

    public function isOutage(): bool
    {
        return self::isAboutOutage($this->event);
    }

    /** Whether the target is down at the time of the event. */
    public static function isAboutOutage(string $event): bool
    {
        return in_array($event, [MonitorEvent::DOWN, MonitorEvent::REMINDER], true);
    }

    /** Six hexadecimal digits, for services that mark messages with a colour. */
    public function colour(): string
    {
        return match (true) {
            $this->isOutage() => 'c62828',
            $this->event === MonitorEvent::UP => '2e7d32',
            $this->event === MonitorEvent::EXPIRING => 'ef6c00',
            default => '607d8b',
        };
    }

    /** For services without a place of their own for the link. A template may have it in the text already. */
    public function textWithLink(): string
    {
        return $this->url === null || str_contains($this->text, $this->url)
            ? $this->text
            : "{$this->text}\n\n{$this->url}";
    }
}
