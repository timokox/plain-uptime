<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\TargetUrl;
use SensitiveParameter;

/** Sends JSON to any address. The format is described in the installation guide, so changes break receivers. */
final readonly class WebhookChannel implements Channel
{
    private const string SIGNATURE_HEADER = 'X-Signature-256';
    /** Set by this class or by curl, or able to break the request. */
    private const array RESERVED_HEADERS = [
        'connection', 'content-length', 'content-type', 'expect', 'host', 'te', 'trailer', 'transfer-encoding',
        'upgrade', 'x-signature-256',
    ];

    public function __construct(private HttpSender $http, private EndpointRules $rules)
    {
    }

    public function fields(): array
    {
        return [
            new Field('url', 'url', isSecret: true),
            new Field('header', 'password', isRequired: false, isSecret: true),
            new Field('signing_key', 'password', isRequired: false, isSecret: true),
        ];
    }

    public function validate(#[SensitiveParameter] array $settings): array
    {
        return array_filter(['url' => $this->rules->error($settings['url']), 'header' => self::headerError($settings['header'])]);
    }

    public function isSameDestination(#[SensitiveParameter] array $before, #[SensitiveParameter] array $after): bool
    {
        return EndpointRules::isSameServer($before['url'], $after['url']);
    }

    public function describe(#[SensitiveParameter] array $settings): string
    {
        return EndpointRules::host($settings['url']);
    }

    public function send(#[SensitiveParameter] array $settings, Message $message, int $timeoutSeconds): void
    {
        $body = Json::encode([
            'id' => $message->id,
            'event' => $message->event,
            'occurred_at' => $message->occurredAt,
            'subject' => $message->subject,
            'text' => $message->text,
            'url' => $message->url,
            'monitor' => $message->monitor,
            'incident' => $message->incident,
            'expires_at' => $message->expiresAt,
        ]);
        $headers = [Json::HEADER];
        if ($settings['header'] !== '') {
            $headers[] = $settings['header'];
        }
        if ($settings['signing_key'] !== '') {
            $signature = hash_hmac('sha256', $body, $settings['signing_key']);
            $headers[] = self::SIGNATURE_HEADER . ": sha256={$signature}";
        }

        $this->http->post(TargetUrl::parse($settings['url']), $headers, $body, $timeoutSeconds);
    }

    private static function headerError(#[SensitiveParameter] string $header): ?string
    {
        return match (true) {
            $header === '' => null,
            preg_match('/\A([A-Za-z0-9!#$%&\'*+.^_`|~-]{1,100}):[ \t]*[^\s]/', $header, $matches) !== 1
                => 'channels.error.header',
            in_array(strtolower($matches[1]), self::RESERVED_HEADERS, true) => 'monitors.error.header_reserved',
            default => null,
        };
    }
}
