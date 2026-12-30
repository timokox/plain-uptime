<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\AddressGuard;
use OutOfBoundsException;

/** All types of channels. */
final readonly class ChannelRegistry
{
    /** @param array<string, Channel> $channels type => channel */
    public function __construct(private array $channels)
    {
    }

    public static function create(MailStore $mail, AddressGuard $guard, string $productName, string $version): self
    {
        $http = new CurlHttpSender($guard, "{$productName}/{$version}");

        $rules = new EndpointRules($guard);

        return new self([
            'email' => new EmailChannel($mail, new Mailer($productName)),
            'webhook' => new WebhookChannel($http, $rules),
            'telegram' => new TelegramChannel($http),
            'discord' => new DiscordChannel($http, $rules),
            'slack' => new SlackChannel($http, $rules),
            'ntfy' => new NtfyChannel($http, $rules),
        ]);
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys($this->channels);
    }

    public function has(string $type): bool
    {
        return isset($this->channels[$type]);
    }

    public function get(string $type): Channel
    {
        return $this->channels[$type] ?? throw new OutOfBoundsException("Unknown type of channel: {$type}");
    }
}
