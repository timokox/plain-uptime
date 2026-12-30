<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\TargetUrl;
use SensitiveParameter;

/** Sends to a webhook of a Discord channel. */
final readonly class DiscordChannel implements Channel
{
    private const int MAX_TITLE_LENGTH = 256;
    private const int MAX_TEXT_LENGTH = 4096;

    public function __construct(private HttpSender $http, private EndpointRules $rules)
    {
    }

    public function fields(): array
    {
        return [new Field('discord_url', 'url', isSecret: true)];
    }

    public function validate(#[SensitiveParameter] array $settings): array
    {
        return array_filter(['discord_url' => $this->rules->error($settings['discord_url'])]);
    }

    public function isSameDestination(#[SensitiveParameter] array $before, #[SensitiveParameter] array $after): bool
    {
        return EndpointRules::isSameServer($before['discord_url'], $after['discord_url']);
    }

    public function describe(#[SensitiveParameter] array $settings): string
    {
        return EndpointRules::host($settings['discord_url']);
    }

    public function send(#[SensitiveParameter] array $settings, Message $message, int $timeoutSeconds): void
    {
        $embed = [
            'title' => mb_substr($message->subject, 0, self::MAX_TITLE_LENGTH),
            'description' => mb_substr($message->text, 0, self::MAX_TEXT_LENGTH),
            'color' => hexdec($message->colour()),
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z', $message->occurredAt),
        ];
        $body = Json::encode([
            'embeds' => [$message->url === null ? $embed : [...$embed, 'url' => $message->url]],
            // A monitor called "@everyone" must not wake everybody up.
            'allowed_mentions' => ['parse' => []],
        ]);
        $this->http->post(TargetUrl::parse($settings['discord_url']), [Json::HEADER], $body, $timeoutSeconds);
    }
}
