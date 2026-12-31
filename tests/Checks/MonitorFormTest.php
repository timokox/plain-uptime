<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\Credentials;
use App\Checks\CredentialStore;
use App\Checks\HttpType;
use App\Checks\MonitorForm;
use App\Core\Crypto;

$post = [
    'name' => ' Shop ',
    'url' => 'https://Example.org',
    'method' => 'GET',
    'interval' => '300',
    'timeout' => '10',
    'expected_statuses' => '200-299,401',
    'is_following_redirects' => '1',
    'confirm_failures' => '2',
    'reminder' => '3600',
];
$create = static fn (bool $isPrivateAllowed): MonitorForm => new MonitorForm(
    new HttpType(new AddressGuard($isPrivateAllowed), new CredentialStore(new Crypto(TEST_KEY)), 'Test'),
);
$form = $create(false);
$errors = static fn (array $changes, mixed ...$stored): array => $form->validate([...$post, ...$changes], ...$stored)['errors'];
$stored = new Credentials('user', 'pass', ['X-Key' => 'secret', 'Accept' => 'text/html']);
$storedNames = ['header_names' => ['X-Key', 'Accept']];

return [
    'valid input becomes values for the database' => function () use ($form, $post): void {
        ['values' => $values, 'errors' => $errors, 'credentials' => $credentials] = $form->validate($post);
        assertSame([], $errors);
        assertSame(true, $credentials->isEmpty());
        assertSame([
            'name' => 'Shop',
            'group_name' => '',
            'target' => 'https://example.org/',
            'interval_seconds' => 300,
            'timeout_seconds' => 10,
            'confirm_failures' => 2,
            'reminder_seconds' => 3600,
            'settings' => [
                'method' => 'GET',
                'expected_statuses' => '200-299, 401',
                'is_following_redirects' => true,
            ],
        ], $values);
    },

    'an empty request names every required field' => function () use ($form): void {
        assertSame(
            ['url', 'method', 'expected_statuses', 'interval', 'timeout', 'confirm_failures', 'reminder'],
            array_keys($form->validate([])['errors']),
        );
    },

    'the suggested values are valid once name and address are filled in' => function () use ($form): void {
        $input = [...$form->defaults(), 'name' => 'a', 'url' => 'https://example.org', 'is_following_redirects' => '1'];
        assertSame([], $form->validate($input)['errors']);
    },

    'values outside the limits are refused' => function () use ($errors): void {
        foreach ([
            ['name', str_repeat('ü', 101)], ['name', "a\nb"], ['name', "\xff"], ['group', str_repeat('ü', 101)], ['group', "a\nb"],
            ['url', 'ftp://example.org'], ['url', 'javascript:alert(1)'], ['url', 'http://127.0.0.1/'], ['url', 'http://[::1]/'], ['url', 'http://user@example.org/'],
            ['method', 'DELETE'], ['method', 'get'],
            ['reminder', ''], ['reminder', '60'], ['interval', '59'], ['interval', '30'], ['interval', ''],
            ['timeout', '0'], ['timeout', '21'], ['timeout', '1.5'], ['timeout', '010'], ['timeout', '-1'],
            ['confirm_failures', '0'], ['confirm_failures', '11'],
            ['expected_statuses', '99'],
        ] as [$field, $value]) {
            assertSame([$field], array_keys($errors([$field => $value])), $field . ' ' . json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE));
        }
        assertSame([], $errors(['name' => str_repeat('ü', 100)]));
    },

    'the address alone is enough' => function () use ($form, $post): void {
        $input = $form->validate([...$post, 'name' => ' ', 'url' => ' Example.org/shop ', 'group' => ' Kunden '])['input'];
        assertSame(['example.org', 'https://example.org/shop', 'Kunden'], [$input['name'], $input['url'], $input['group']]);
    },

    'internal addresses are possible when the setting allows them' => function () use ($create, $post): void {
        $form = $create(true);
        assertSame([], $form->validate([...$post, 'url' => 'http://127.0.0.1:8080/'])['errors']);
    },

    'user name and password belong together' => function () use ($form, $post, $errors): void {
        $credentials = $form->validate([...$post, 'username' => 'user', 'password' => ' pa:ss '])['credentials'];
        assertSame(['user', ' pa:ss '], [$credentials->username, $credentials->password]);
        assertSame(['password'], array_keys($errors(['username' => 'user'])));
        assertSame(['username'], array_keys($errors(['password' => 'pass'])));
        assertSame(['username'], array_keys($errors(['username' => 'a:b', 'password' => 'pass'])));
        assertSame(['password'], array_keys($errors(['username' => 'a', 'password' => "x\r\ny"])));
    },

    'headers are checked row by row' => function () use ($form, $post, $errors): void {
        $headers = static fn (array $rows): array => ['header_names' => array_keys($rows), 'header_values' => array_values($rows)];
        $credentials = $form->validate([...$post, ...$headers(['X-Key' => ' a b ', 'Accept' => '*/*'])])['credentials'];
        assertSame(['X-Key' => 'a b', 'Accept' => '*/*'], $credentials->headers);
        foreach ([
            ['X Key' => 'a'], ['X:Key' => 'a'], ["X\r\nY" => 'a'], ['Ü' => 'a'], ['' => 'a'],
            ['Host' => 'a'], ['content-LENGTH' => '1'], ['X-Key' => ''], ['X-Key' => "a\r\nX-Other: b"],
        ] as $rows) {
            assertSame(['header_0'], array_keys($errors($headers($rows))), json_encode($rows));
        }
        assertSame(['header_1'], array_keys($errors($headers(['X-Key' => 'a', 'x-key' => 'b']))));
    },

    'empty secrets keep what is stored' => function () use ($form, $post, $stored, $storedNames): void {
        $result = $form->validate([...$post, ...$storedNames], $stored, 'https://example.org/old');
        assertSame([], $result['errors']);
        assertTrue($result['credentials'] == $stored);
    },

    'secrets can be replaced and removed one by one' => function () use ($form, $post, $stored): void {
        $result = $form->validate([
            ...$post,
            'is_login_removed' => '1',
            'header_names' => ['x-key', ''],
            'header_values' => ['new', ''],
        ], $stored, 'https://example.org/');
        assertTrue($result['credentials'] == new Credentials(null, null, ['x-key' => 'new']));
    },

    'stored secrets never move to another server' => function () use ($form, $post, $stored, $storedNames, $errors): void {
        foreach (['http://example.org/', 'https://example.org:8443/', 'https://other.example/'] as $url) {
            $result = $form->validate([...$post, ...$storedNames, 'url' => $url], $stored, 'https://example.org/');
            assertSame(['username', 'header_0', 'header_1'], array_keys($result['errors']), $url);
            assertSame(true, $result['credentials']->isEmpty());
        }
        assertSame([], $errors(
            ['url' => 'https://other.example/', 'is_login_removed' => '1'],
            $stored,
            'https://example.org/',
        ));
    },

    'the input for showing the form again contains no secrets' => function () use ($form, $post, $stored): void {
        $result = $form->validate([
            ...$post, 'username' => 'hidden-1', 'password' => 'hidden-2',
            'header_names' => ['X-Key'], 'header_values' => ['hidden-3'],
        ]);
        assertTrue(!str_contains(json_encode($result['input']), 'hidden'));
        $input = $form->fromMonitor($result['values'], $stored);
        assertSame(['X-Key', 'Accept', '', '', ''], $input['header_names']);
        assertTrue(!str_contains(json_encode($input), 'secret'));
    },
];
