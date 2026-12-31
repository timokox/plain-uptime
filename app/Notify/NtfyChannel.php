<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\MonitorEvent;
use App\Checks\TargetUrl;
use SensitiveParameter;

/**
 * Sends to a topic on ntfy.sh or another ntfy server. As JSON to the server instead of to the address of
 * the topic, because headers could not carry every character of the title.
 */
final readonly class NtfyChannel implements Channel
{
    /** ntfy turns longer texts into an attachment. */
    private const int MAX_TEXT_BYTES = 4000;
    private const int DEFAULT_PRIORITY = 3;
    private const int HIGH_PRIORITY = 4;

    public function __construct(private HttpSender $http, private EndpointRules $rules)
    {
    }

    public function fields(): array
    {
        return [
            new Field('ntfy_server', 'url'),
            // Whoever knows the topic can read along.
            new Field('ntfy_topic', 'password', isSecret: true),
            new Field('ntfy_token', 'password', isRequired: false, isSecret: true),
        ];
    }

    public function validate(#[SensitiveParameter] array $settings): array
    {
        $isTopic = preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $settings['ntfy_topic']) === 1;
        $isToken = preg_match('/\A[\x21-\x7e]*\z/', $settings['ntfy_token']) === 1;

        return array_filter([
            'ntfy_server' => $this->serverError($settings['ntfy_server']),
            'ntfy_topic' => $isTopic ? null : 'channels.error.ntfy_topic',
            'ntfy_token' => $isToken ? null : 'channels.error.ntfy_token',
        ]);
    }

    public function isSameDestination(#[SensitiveParameter] array $before, #[SensitiveParameter] array $after): bool
    {
        return EndpointRules::isSameServer($before['ntfy_server'], $after['ntfy_server']);
    }

    public function describe(#[SensitiveParameter] array $settings): string
    {
        return EndpointRules::host($settings['ntfy_server']);
    }

    public function send(#[SensitiveParameter] array $settings, Message $message, int $timeoutSeconds): void
    {
        $values = [
            'topic' => $settings['ntfy_topic'],
            'title' => $message->subject,
            'message' => mb_strcut($message->text, 0, self::MAX_TEXT_BYTES),
            'priority' => $message->isOutage() ? self::HIGH_PRIORITY : self::DEFAULT_PRIORITY,
            'tags' => match (true) {
                $message->isOutage() => ['rotating_light'],
                $message->event === MonitorEvent::UP => ['white_check_mark'],
                $message->event === MonitorEvent::EXPIRING => ['warning'],
                default => [],
            },
        ];
        $headers = [Json::HEADER];
        if ($settings['ntfy_token'] !== '') {
            $headers[] = "Authorization: Bearer {$settings['ntfy_token']}";
        }
        $body = Json::encode($message->url === null ? $values : [...$values, 'click' => $message->url]);
        $this->http->post(TargetUrl::parse($settings['ntfy_server']), $headers, $body, $timeoutSeconds);
    }

    /** People tend to copy the address of the topic, where JSON would arrive as plain text. */
    private function serverError(string $server): ?string
    {
        $error = $this->rules->error($server);
        if ($error !== null) {
            return $error;
        }

        return TargetUrl::parse($server)->pathAndQuery === '/' ? null : 'channels.error.ntfy_server';
    }
}
