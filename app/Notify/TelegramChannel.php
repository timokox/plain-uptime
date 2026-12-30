<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\TargetUrl;
use SensitiveParameter;

/** Sends through the bot API of Telegram. The text has no formatting, so nothing in it needs escaping. */
final readonly class TelegramChannel implements Channel
{
    private const string API = 'https://api.telegram.org';
    private const int MAX_LENGTH = 4096;

    public function __construct(private HttpSender $http)
    {
    }

    public function fields(): array
    {
        return [new Field('bot_token', 'password', isSecret: true), new Field('chat_id')];
    }

    public function validate(#[SensitiveParameter] array $settings): array
    {
        return array_filter([
            'bot_token' => preg_match('/\A[0-9]{3,20}:[A-Za-z0-9_-]{20,100}\z/', $settings['bot_token']) === 1
                ? null : 'channels.error.bot_token',
            'chat_id' => preg_match('/\A(?:-?[0-9]{1,20}|@[A-Za-z0-9_]{4,32})\z/', $settings['chat_id']) === 1
                ? null : 'channels.error.chat_id',
        ]);
    }

    /** The token only ever goes to Telegram. */
    public function isSameDestination(#[SensitiveParameter] array $before, #[SensitiveParameter] array $after): bool
    {
        return true;
    }

    public function describe(#[SensitiveParameter] array $settings): string
    {
        return $settings['chat_id'];
    }

    public function send(#[SensitiveParameter] array $settings, Message $message, int $timeoutSeconds): void
    {
        $body = Json::encode([
            'chat_id' => $settings['chat_id'],
            'text' => mb_substr("{$message->subject}\n\n{$message->textWithLink()}", 0, self::MAX_LENGTH),
            'link_preview_options' => ['is_disabled' => true],
        ]);
        $url = TargetUrl::parse(self::API . "/bot{$settings['bot_token']}/sendMessage");
        $this->http->post($url, [Json::HEADER], $body, $timeoutSeconds);
    }
}
