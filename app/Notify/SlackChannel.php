<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\TargetUrl;
use SensitiveParameter;

/** Sends to an incoming webhook of Slack, or of a service that understands the same format. */
final readonly class SlackChannel implements Channel
{
    public function __construct(private HttpSender $http, private EndpointRules $rules)
    {
    }

    public function fields(): array
    {
        return [new Field('slack_url', 'url', isSecret: true)];
    }

    public function validate(#[SensitiveParameter] array $settings): array
    {
        return array_filter(['slack_url' => $this->rules->error($settings['slack_url'])]);
    }

    public function isSameDestination(#[SensitiveParameter] array $before, #[SensitiveParameter] array $after): bool
    {
        return EndpointRules::isSameServer($before['slack_url'], $after['slack_url']);
    }

    public function describe(#[SensitiveParameter] array $settings): string
    {
        return EndpointRules::host($settings['slack_url']);
    }

    public function send(#[SensitiveParameter] array $settings, Message $message, int $timeoutSeconds): void
    {
        $body = Json::encode([
            'text' => self::escape($message->subject),
            'mrkdwn' => false,
            'attachments' => [[
                'color' => '#' . $message->colour(),
                'text' => self::escape($message->textWithLink()),
                // No field with formatting: an underscore in a name is only an underscore.
                'mrkdwn_in' => [],
            ]],
        ]);
        $this->http->post(TargetUrl::parse($settings['slack_url']), [Json::HEADER], $body, $timeoutSeconds);
    }

    /** Slack reads these three as the start of links and mentions, such as "<!channel>". */
    private static function escape(string $text): string
    {
        return strtr($text, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;']);
    }
}
