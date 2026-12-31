<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\TargetUrl;
use App\Notify\ChannelException;
use App\Notify\ChannelForm;
use App\Notify\CurlHttpSender;
use App\Notify\EndpointRules;
use App\Notify\HttpSender;
use App\Notify\Message;
use App\Notify\WebhookChannel;

final class FakeHttpSender implements HttpSender
{
    /** @var list<array{url: string, headers: list<string>, body: string}> */
    public array $requests = [];

    public function post(TargetUrl $url, array $headers, string $body, int $timeoutSeconds): void
    {
        $this->requests[] = ['url' => (string) $url, 'headers' => $headers, 'body' => $body];
    }
}

$webhook = static fn (HttpSender $http = new FakeHttpSender()): WebhookChannel => new WebhookChannel($http, new EndpointRules(new AddressGuard(false)));
$settings = ['url' => 'https://example.org/hook?token=abc', 'header' => 'Authorization: Bearer abcdefgh', 'signing_key' => 'signing'];
$post = [
    'name' => 'Hook', 'locale' => 'en', 'timezone' => 'UTC', 'is_enabled' => '1', 'monitors' => ['3', 'x', '3', '7'],
    'url' => 'https://example.org/hook', 'header' => '', 'signing_key' => '',
];

return [
    'a webhook sends signed JSON with its header' => function () use ($webhook, $settings): void {
        $http = new FakeHttpSender();
        $monitor = ['id' => 7, 'name' => 'Shöp', 'target' => 'https://example.org/'];
        $webhook($http)->send($settings, new Message('monitor.down', 'Down', 'Text', 100, 'https://s.example/m', 5, $monitor, ['id' => 9]), 10);
        ['url' => $url, 'headers' => $headers, 'body' => $body] = $http->requests[0];
        assertSame($settings['url'], $url);
        assertSame([
            'Content-Type: application/json',
            'Authorization: Bearer abcdefgh',
            'X-Signature-256: sha256=' . hash_hmac('sha256', $body, 'signing'),
        ], $headers);
        assertSame([
            'id' => 5, 'event' => 'monitor.down', 'occurred_at' => 100, 'subject' => 'Down', 'text' => 'Text',
            'url' => 'https://s.example/m', 'monitor' => $monitor, 'incident' => ['id' => 9], 'expires_at' => null,
        ], json_decode($body, true));
    },

    'a webhook refuses internal addresses and damaged headers' => function () use ($webhook, $settings): void {
        $errors = static fn (array $changes): array => $webhook()->validate([...$settings, ...$changes]);
        assertSame([], $errors([]));
        assertSame([], $errors(['header' => '']));
        assertSame(['url' => 'monitors.error.blocked_address'], $errors(['url' => 'http://127.0.0.1/']));
        assertSame(['url' => 'channels.error.url_credentials'], $errors(['url' => 'https://a:b@example.org/']));
        assertSame(['header' => 'channels.error.header'], $errors(['header' => 'Authorization']));
        assertSame(['header' => 'monitors.error.header_reserved'], $errors(['header' => 'Host: example.net']));
        assertSame('example.org', $webhook()->describe($settings));
    },

    'the form keeps empty secrets only for the same server' => function () use ($webhook, $settings, $post): void {
        $validate = static fn (array $changes): array => ChannelForm::validate($webhook(), [...$post, ...$changes], $settings);
        $kept = $validate(['url' => '']);
        assertSame([[], $settings, [3, 7]], [$kept['errors'], $kept['settings'], $kept['input']['monitors']]);
        assertSame(false, array_key_exists('url', $kept['input']), 'secret in the form');
        assertSame('signing', $validate(['url' => 'https://example.org/other'])['settings']['signing_key']);
        assertSame(['header', 'signing_key'], array_keys($validate(['url' => 'https://evil.example/'])['errors']));
        $removed = $validate(['url' => 'https://evil.example/', 'is_header_removed' => '1', 'is_signing_key_removed' => '1']);
        assertSame([[], '', ''], [$removed['errors'], $removed['settings']['header'], $removed['settings']['signing_key']]);
    },

    'the form names missing and damaged fields' => function () use ($webhook, $post): void {
        assertSame(['name', 'locale', 'timezone', 'url'], array_keys(ChannelForm::validate($webhook(), [])['errors']));
        assertSame(['header'], array_keys(ChannelForm::validate($webhook(), [...$post, 'header' => "X: a\r\nY: b"])['errors']));
    },

    'details of an error contain neither secrets nor whole addresses' => function (): void {
        $error = new ChannelException('status', "bad token abcdefgh\n at https://example.org/hook/xyz?a=b \xff");
        assertSame(
            "bad token *** at https://example.org/… ?",
            str_replace("\u{FFFD}", '?', (string) $error->withoutSecrets(['Authorization: Bearer abcdefgh', ''])->detail),
        );
        assertSame(500, mb_strlen((string) (new ChannelException('status', str_repeat('ä', 900)))->withoutSecrets([])->detail));
    },

    'only a status from 200 to 299 is a success, and redirects are not followed' => function (): void {
        $post = static fn (string $url, bool $isPrivateAllowed = true) => (new CurlHttpSender(new AddressGuard($isPrivateAllowed), 'Test'))
            ->post(TargetUrl::parse($url), ['X-A: b'], '{}', 1);
        $error = static function (string $path) use ($post): string {
            try {
                $post(testTarget($path));
                return 'sent';
            } catch (ChannelException $exception) {
                return $exception->error;
            }
        };
        assertSame(['sent', 'status', 'status', 'timeout'], array_map($error, ['/status/204', '/status/500', '/status/302', '/slow/3000']));
        assertThrows(ChannelException::class, fn () => $post('http://127.0.0.1:8199/', false));
    },
];
