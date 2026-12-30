<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\TargetUrl;
use App\Notify\DiscordChannel;
use App\Notify\EndpointRules;
use App\Notify\HttpSender;
use App\Notify\Message;
use App\Notify\NtfyChannel;
use App\Notify\SlackChannel;
use App\Notify\TelegramChannel;

/** Keeps the last request, with its body decoded. */
$http = new class implements HttpSender {
    public string $url = '';
    /** @var list<string> */
    public array $headers = [];
    /** @var array<string, mixed> */
    public array $body = [];

    public function post(TargetUrl $url, array $headers, string $body, int $timeoutSeconds): void
    {
        [$this->url, $this->headers, $this->body] = [(string) $url, $headers, json_decode($body, true)];
    }
};
$rules = new EndpointRules(new AddressGuard(false));
$message = static fn (string $event = 'monitor.down', string $text = 'Text', ?string $url = 'https://s.example/m?a=1&b=2'): Message
    => new Message($event, 'Down: <!channel> & @everyone', $text, 1_782_900_000, $url);
$telegram = ['bot_token' => '12345:abcdefghijklmnopqrstuvwxyz', 'chat_id' => '-100200'];
$ntfy = ['ntfy_server' => 'https://ntfy.sh', 'ntfy_topic' => 'my-topic', 'ntfy_token' => ''];

return [
    'Telegram gets plain text with the link' => function () use ($http, $message, $telegram): void {
        (new TelegramChannel($http))->send($telegram, $message(), 10);
        assertSame('https://api.telegram.org/bot12345:abcdefghijklmnopqrstuvwxyz/sendMessage', $http->url);
        assertSame([
            'chat_id' => '-100200',
            'text' => "Down: <!channel> & @everyone\n\nText\n\nhttps://s.example/m?a=1&b=2",
            'link_preview_options' => ['is_disabled' => true],
        ], $http->body);
        (new TelegramChannel($http))->send($telegram, $message(text: str_repeat('ä', 5_000)), 10);
        assertSame(4_096, mb_strlen($http->body['text']));
    },

    'a Telegram token and chat are checked' => function () use ($http, $telegram): void {
        $channel = new TelegramChannel($http);
        $errors = static fn (array $changes): array => $channel->validate([...$telegram, ...$changes]);
        assertSame([[], []], [$errors([]), $errors(['chat_id' => '@my_channel'])]);
        foreach (['abc', '12345:abc/../x', '12345:' . str_repeat('a', 25) . '/x'] as $token) {
            assertSame(['bot_token' => 'channels.error.bot_token'], $errors(['bot_token' => $token]));
        }
        assertSame(['chat_id' => 'channels.error.chat_id'], $errors(['chat_id' => 'my channel']));
        assertSame('-100200', $channel->describe($telegram));
    },

    'Discord gets an embed that mentions nobody' => function () use ($http, $rules, $message): void {
        $channel = new DiscordChannel($http, $rules);
        $channel->send(['discord_url' => 'https://discord.com/api/webhooks/1/abc'], $message(), 10);
        assertSame('https://discord.com/api/webhooks/1/abc', $http->url);
        assertSame([
            'embeds' => [[
                'title' => 'Down: <!channel> & @everyone', 'description' => 'Text', 'color' => 0xc62828,
                'timestamp' => '2026-07-01T10:00:00Z', 'url' => 'https://s.example/m?a=1&b=2',
            ]],
            'allowed_mentions' => ['parse' => []],
        ], $http->body);
        $channel->send(['discord_url' => 'https://discord.com/api/webhooks/1/abc'], $message('monitor.up', url: null), 10);
        assertSame([0x2e7d32, false], [$http->body['embeds'][0]['color'], isset($http->body['embeds'][0]['url'])]);
    },

    'Slack gets escaped text without formatting' => function () use ($http, $rules, $message): void {
        (new SlackChannel($http, $rules))->send(['slack_url' => 'https://hooks.slack.com/services/a/b'], $message(text: 'a < b'), 10);
        assertSame([
            'text' => 'Down: &lt;!channel&gt; &amp; @everyone',
            'mrkdwn' => false,
            'attachments' => [[
                'color' => '#c62828', 'text' => "a &lt; b\n\nhttps://s.example/m?a=1&amp;b=2", 'mrkdwn_in' => [],
            ]],
        ], $http->body);
    },

    'ntfy gets JSON at the address of the server, urgent only for outages' => function () use ($http, $rules, $message, $ntfy): void {
        $channel = new NtfyChannel($http, $rules);
        $channel->send([...$ntfy, 'ntfy_token' => 'tk_abc'], $message(), 10);
        assertSame(['https://ntfy.sh/', ['Content-Type: application/json', 'Authorization: Bearer tk_abc']], [$http->url, $http->headers]);
        assertSame([
            'topic' => 'my-topic', 'title' => 'Down: <!channel> & @everyone', 'message' => 'Text', 'priority' => 4,
            'tags' => ['rotating_light'], 'click' => 'https://s.example/m?a=1&b=2',
        ], $http->body);
        $priorities = [];
        foreach (['monitor.reminder', 'monitor.up', 'channel.test'] as $event) {
            $channel->send($ntfy, $message($event, str_repeat('ä', 3_000)), 10);
            $priorities[] = $http->body['priority'];
        }
        assertSame([[4, 3, 3], 1, 4_000], [$priorities, count($http->headers), strlen($http->body['message'])]);
    },

    'ntfy settings are checked, and a new server needs topic and token again' => function () use ($http, $rules, $ntfy): void {
        $channel = new NtfyChannel($http, $rules);
        $errors = static fn (array $changes): array => $channel->validate([...$ntfy, ...$changes]);
        assertSame([], $errors([]));
        assertSame(['ntfy_server' => 'channels.error.ntfy_server'], $errors(['ntfy_server' => 'https://ntfy.sh/my-topic']));
        assertSame(['ntfy_server' => 'monitors.error.blocked_address'], $errors(['ntfy_server' => 'http://127.0.0.1/']));
        assertSame(['ntfy_topic' => 'channels.error.ntfy_topic'], $errors(['ntfy_topic' => 'a/b']));
        assertSame(['ntfy_token' => 'channels.error.ntfy_token'], $errors(['ntfy_token' => 'a b']));
        assertSame(false, $channel->isSameDestination($ntfy, [...$ntfy, 'ntfy_server' => 'https://evil.example']));
        $secrets = array_filter($channel->fields(), static fn ($field): bool => $field->isSecret);
        assertSame(['ntfy_topic', 'ntfy_token'], array_values(array_column($secrets, 'name')));
        assertSame('ntfy.sh', $channel->describe($ntfy));
    },

    'Discord and Slack refuse internal addresses and show only the host' => function () use ($http, $rules): void {
        foreach (['discord_url' => new DiscordChannel($http, $rules), 'slack_url' => new SlackChannel($http, $rules)] as $field => $channel) {
            assertSame([$field => 'monitors.error.blocked_address'], $channel->validate([$field => 'http://10.0.0.1/x']));
            assertSame('example.org', $channel->describe([$field => 'https://example.org/secret']));
        }
    },

    'a link that is already in the text is not repeated' => function () use ($message): void {
        assertSame('See https://s.example/m?a=1&b=2', $message(text: 'See https://s.example/m?a=1&b=2')->textWithLink());
        assertSame('Text', $message(url: null)->textWithLink());
    },
];
