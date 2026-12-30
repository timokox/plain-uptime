<?php

declare(strict_types=1);

namespace App\Notify;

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
    ) {}
}
