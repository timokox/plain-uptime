<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CheckResult;
use App\Checks\Credentials;
use App\Checks\CredentialStore;
use App\Checks\Keyword;
use App\Checks\MonitorForm;
use App\Checks\MonitorTypes;
use App\Core\Crypto;

$type = MonitorTypes::create(new AddressGuard(true), new CredentialStore(new Crypto(TEST_KEY)), 'Test')->get('keyword');
$check = static fn (string $url, array $settings = []): CheckResult => $type->create([
    'target' => $url,
    'timeout_seconds' => 2,
    'settings' => [
        'method' => 'GET', 'expected_statuses' => '200-399', 'is_following_redirects' => true,
        'keyword' => 'Grösse', 'keyword_mode' => 'present', 'is_case_sensitive' => false, ...$settings,
    ],
], static fn (string $host): array => [], 5)->run();
$text = static fn (string $body, string $more = ''): string => testTarget('/text/plain?body=' . rawurlencode($body) . $more);
$post = [
    'url' => 'example.org', 'method' => 'GET', 'interval' => '300', 'timeout' => '10', 'expected_statuses' => '200-399',
    'confirm_failures' => '2', 'reminder' => '0', 'keyword' => ' Willkommen ', 'keyword_mode' => 'absent',
];

return [
    'the text has to occur' => function () use ($check, $text): void {
        $result = $check($text('Die GRÖSSE zählt'));
        assertSame([true, 200, null], [$result->isOk, $result->statusCode, $result->error]);
        assertSame([false, 'keyword_missing'], [$check($text('nichts'))->isOk, $check($text('nichts'))->error]);
        assertSame('keyword_missing', $check($text('GRÖSSE'), ['is_case_sensitive' => true])->error);
    },

    'the text must not occur' => function () use ($check, $text): void {
        assertSame(true, $check($text('nichts'), ['keyword_mode' => 'absent'])->isOk);
        assertSame('keyword_found', $check($text('Grösse'), ['keyword_mode' => 'absent'])->error);
    },

    'the status comes first, and redirects lead to the text' => function () use ($check, $text): void {
        assertSame('status', $check(testTarget('/status/500'), ['keyword' => 'ok'])->error);
        assertSame(true, $check(testTarget('/redirect/302?to=' . rawurlencode($text('Grösse'))))->isOk);
    },

    'compressed answers are searched as well' => function () use ($check): void {
        assertSame(true, $check(testTarget('/text/gzip?body=' . rawurlencode('Grösse')))->isOk);
    },

    'only the first megabyte is read' => function () use ($check, $text): void {
        assertSame(true, $check($text('Grösse', '&before=1000000'))->isOk);
        assertSame('keyword_missing', $check($text('Grösse', '&before=' . Keyword::MAX_BYTES))->error);
    },

    'an incomplete or endless answer is not mistaken for a missing text' => function () use ($check): void {
        assertSame('no_answer', $check(testTarget('/cut'), ['keyword_mode' => 'absent'])->error);
        assertSame('timeout', $check(testTarget('/slow/3000'), ['keyword_mode' => 'absent'])->error);
    },

    'other encodings are converted' => function (): void {
        $keyword = new Keyword('Grösse');
        $latin = mb_convert_encoding('Grösse', 'ISO-8859-1', 'UTF-8');
        assertSame(true, $keyword->isFulfilledBy($latin, 'text/html; charset=iso-8859-1'));
        assertSame(true, $keyword->isFulfilledBy('<meta charset="iso-8859-1">' . $latin, 'text/html'));
        assertSame(true, $keyword->isFulfilledBy($latin, null));
        assertSame(true, $keyword->isFulfilledBy(str_pad('Grösse', Keyword::MAX_BYTES - 1, '-') . "\xc3", null));
        assertSame(true, $keyword->isFulfilledBy('Grösse', 'text/html; charset=unknown'));
        assertSame(false, $keyword->isFulfilledBy('', null));
    },

    'the form asks for a text and refuses HEAD' => function () use ($type, $post): void {
        $form = new MonitorForm($type);
        $result = $form->validate($post);
        assertSame([], $result['errors']);
        assertSame(['Willkommen', 'absent', false], array_slice(array_values($result['values']['settings']), -3));
        assertSame('Willkommen', $form->fromMonitor($result['values'], new Credentials())['keyword']);
        foreach ([['keyword', ' '], ['keyword', str_repeat('a', 201)], ['keyword_mode', 'x'], ['method', 'HEAD']] as [$field, $value]) {
            assertSame([$field], array_keys($form->validate([...$post, $field => $value])['errors']));
        }
    },
];
