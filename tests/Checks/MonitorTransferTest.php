<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CheckFailure;
use App\Checks\Credentials;
use App\Checks\CredentialStore;
use App\Checks\ImportedMonitor;
use App\Checks\MonitorExport;
use App\Checks\MonitorForm;
use App\Checks\MonitorImport;
use App\Checks\MonitorTypes;
use App\Core\Crypto;
use App\Core\Db;
use App\Repos\ChannelRepo;
use App\Repos\MonitorRepo;

$store = new CredentialStore(new Crypto(TEST_KEY));
$types = MonitorTypes::create(new AddressGuard(false), $store, 'Test');
$import = static fn (Db $db): MonitorImport => new MonitorImport($db, new MonitorRepo($db), new ChannelRepo($db), $types);
$export = static fn (Db $db): string => new MonitorExport($types, $store)->toJson(new MonitorRepo($db)->all());

/** Creates a monitor the way the form does. */
$add = static function (Db $db, string $type, array $input, Credentials $credentials = new Credentials()) use ($types, $store): int {
    $form = new MonitorForm($types->get($type));
    $result = $form->validate(array_map(
        static fn (mixed $value): mixed => is_bool($value) ? (string) (int) $value : $value,
        [...$form->defaults(), ...$input],
    ));
    assertSame([], $result['errors']);
    $values = [...$result['values'], 'settings' => $store->addTo($result['values']['settings'], $credentials)];

    return new MonitorRepo($db)->create($type, $values, 0, 0, $type === 'heartbeat' ? str_repeat('ab', 16) : null);
};
$addAll = static function (Db $db) use ($add): void {
    $add($db, 'http', ['url' => 'https://example.org/ü?a=1', 'name' => 'Web "1" <b>', 'group' => 'G', 'is_following_redirects' => false, 'reminder' => '3600']);
    $add($db, 'keyword', ['url' => 'https://example.org/', 'keyword' => '123', 'keyword_mode' => 'absent', 'is_case_sensitive' => true]);
    $add($db, 'tls', ['host' => 'example.org', 'warn_days' => '30']);
    $add($db, 'tcp', ['host' => '2606:4700::1111', 'port' => '25', 'timeout' => '3']);
    $add($db, 'dns', ['domain' => 'example.org', 'record_type' => 'MX', 'expected' => "10 a.example.org\nb.example.org"]);
    $add($db, 'heartbeat', ['name' => 'Backup', 'interval' => '86400', 'grace' => '3600']);
};
$file = static fn (array $monitors, array $changes = []): string => json_encode([
    'format' => 'uptime-monitors', 'version' => 1, 'monitors' => $monitors, ...$changes,
], JSON_THROW_ON_ERROR);
$shape = static fn (Db $db): array => array_map(static fn (array $monitor): array => array_intersect_key($monitor, array_flip([
    'name', 'group_name', 'type', 'target', 'settings', 'interval_seconds', 'timeout_seconds', 'confirm_failures', 'reminder_seconds', 'state',
])), new MonitorRepo($db)->all());

return [
    'all types survive the way into another installation' => fn () => withMigratedDb(
        function (Db $from) use ($addAll, $export, $import, $shape): void {
            $addAll($from);
            $json = $export($from);
            withMigratedDb(function (Db $to) use ($from, $json, $export, $import, $shape): void {
                assertSame(6, $import($to)->import($json, 100));
                assertSame($shape($from), $shape($to));
                assertSame($json, $export($to));
            });
        },
    ),

    'existing monitors are skipped, also after a changed interval' => fn () => withMigratedDb(
        function (Db $db) use ($addAll, $export, $import): void {
            $addAll($db);
            $json = str_replace('"interval": 300', '"interval": 600', $export($db));
            assertSame([true], array_values(array_unique(array_column($import($db)->read($json), 'isKnown'))));
            assertSame(0, $import($db)->import($json, 100));
            assertSame(6, count(new MonitorRepo($db)->all()));
        },
    ),

    'the same entry twice counts once, but another record of the same domain is a monitor of its own' => fn () => withMigratedDb(
        function (Db $db) use ($file, $import): void {
            $entry = ['type' => 'dns', 'domain' => 'example.org', 'record_type' => 'A'];
            $json = $file([$entry, $entry, [...$entry, 'record_type' => 'MX']]);
            assertSame([false, true, false], array_column($import($db)->read($json), 'isKnown'));
            assertSame(2, $import($db)->import($json, 100));
        },
    ),

    'the file contains no secrets, and such monitors arrive paused' => fn () => withMigratedDb(
        function (Db $from) use ($add, $export, $import): void {
            $add($from, 'http', ['url' => 'https://example.org/'], new Credentials('secret-user', 'secret-pass', ['X-Secret' => 'secret-value']));
            $add($from, 'heartbeat', ['name' => 'Backup']);
            $json = $export($from);
            foreach (['secret', 'X-Secret', str_repeat('ab', 16), 'credentials":"'] as $secret) {
                assertTrue(!str_contains($json, $secret), $secret);
            }
            withMigratedDb(function (Db $to) use ($json, $import): void {
                $import($to)->import($json, 100);
                [$heartbeat, $http] = new MonitorRepo($to)->all();
                assertSame(['paused', false], [$http['state'], isset($http['settings']['credentials'])]);
                assertSame('pending', $heartbeat['state']);
                assertTrue(preg_match('/\A[0-9a-f]{32}\z/', $heartbeat['heartbeat_token']) === 1);
                assertTrue($heartbeat['heartbeat_token'] !== str_repeat('ab', 16));
            });
        },
    ),

    'unreadable credentials count as credentials' => fn () => withMigratedDb(function (Db $db) use ($add, $types): void {
        $add($db, 'http', ['url' => 'https://example.org/'], new Credentials('user', 'pass'));
        $other = new CredentialStore(new Crypto(strrev(TEST_KEY)));
        $json = new MonitorExport($types, $other)->toJson(new MonitorRepo($db)->all());
        assertSame(true, json_decode($json, true)['monitors'][0]['has_credentials']);
    }),

    'a paused monitor stays paused' => fn () => withMigratedDb(function (Db $db) use ($file, $import): void {
        $import($db)->import($file([['type' => 'http', 'url' => 'example.org', 'is_paused' => true]]), 100);
        assertSame('paused', new MonitorRepo($db)->all()[0]['state']);
    }),

    'a file cannot bring credentials along' => fn () => withMigratedDb(function (Db $db) use ($file, $import): void {
        $import($db)->import($file([[
            'type' => 'http', 'url' => 'https://example.org/', 'username' => 'a', 'password' => 'b',
            'header_names' => ['X-Key'], 'header_values' => ['c'], 'settings' => ['credentials' => 'x'],
        ]]), 100);
        assertSame(['method', 'expected_statuses', 'is_following_redirects'], array_keys(new MonitorRepo($db)->all()[0]['settings']));
    }),

    'the rules of the form apply, and valid monitors are still imported' => fn () => withMigratedDb(
        function (Db $db) use ($file, $import): void {
            $http = ['type' => 'http', 'url' => 'https://example.org/'];
            $json = $file([
                $http,
                [...$http, 'interval' => 61],
                [...$http, 'url' => 'http://127.0.0.1/'],
                [...$http, 'name' => ['x'], 'timeout' => 1.5],
                ['type' => 'exec'],
                ['type' => ['http']],
                'text',
                ['type' => 'heartbeat'],
            ]);
            $read = $import($db)->read($json);
            assertSame(
                [[], ['interval'], ['url'], ['timeout'], ['type'], ['type'], ['type'], ['name']],
                array_map(static fn (ImportedMonitor $monitor): array => array_keys($monitor->errors), $read),
            );
            foreach ($read as $monitor) {
                foreach ($monitor->errors as $error) {
                    assertTrue(translation('en', $error) !== null, $error);
                }
            }
            assertSame(1, $import($db)->import($json, 100));
        },
    ),

    'new monitors use the default channels' => fn () => withMigratedDb(function (Db $db) use ($file, $import): void {
        $channel = addTestChannel($db, []);
        $import($db)->import($file([['type' => 'http', 'url' => 'example.org']]), 100);
        assertSame([$channel], array_column(new ChannelRepo($db)->ofMonitor(new MonitorRepo($db)->all()[0]['id']), 'id'));
    }),

    'other files are refused with a reason' => fn () => withMigratedDb(function (Db $db) use ($file, $import): void {
        $entry = ['type' => 'http', 'url' => 'example.org'];
        foreach ([
            ['', 'format'], ['{', 'format'], ['[]', 'format'], ['null', 'format'], ['"x"', 'format'], ["{\"a\":\"\xff\"}", 'format'],
            [$file([$entry], ['format' => 'other']), 'format'],
            [$file([$entry], ['monitors' => 'x']), 'format'],
            [$file([$entry], ['version' => 2]), 'version'],
            [$file([]), 'empty'],
            [$file(array_fill(0, 501, $entry)), 'too_many'],
            [str_repeat(' ', 1_000_001), 'too_large'],
        ] as [$json, $expected]) {
            $error = assertThrows(CheckFailure::class, fn () => $import($db)->import($json, 100));
            assertSame($expected, $error->error, substr($json, 0, 60));
            assertTrue(translation('en', "transfer.error.{$expected}") !== null);
        }
        assertSame(1, count($import($db)->read("\xEF\xBB\xBF" . $file([$entry]))));
    }),
];
