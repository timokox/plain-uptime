<?php

declare(strict_types=1);

use App\Install\CheckResult;
use App\Install\CheckStatus;
use App\Install\SystemCheck;

/** Calls $test with a project root that has config/ and storage/. */
$withRoot = static fn (callable $test) => withTempDir(function (string $root) use ($test): void {
    mkdir($root . '/config');
    mkdir($root . '/storage');
    $test($root);
});

/** @param list<CheckResult> $results */
$find = static function (array $results, string $name): CheckResult {
    foreach ($results as $result) {
        if ($result->name === $name) {
            return $result;
        }
    }
    throw new AssertionError("no result for {$name}");
};

/** Answers the ping like the application does, everything else with $status. */
$server = static fn (int $status, string $body = ''): Closure => static fn (string $url): array =>
    str_ends_with($url, '/index.php?r=/install/ping')
        ? ['status' => 200, 'body' => SystemCheck::PING_ANSWER]
        : ['status' => $status, 'body' => $body];
$notFound = $server(404);

/** Status of the storage check for a server that answers with $http. */
$protection = static function (string $root, string $basePath, Closure $http) use ($find): string {
    $check = new SystemCheck($root, $basePath, 'https://example.org', $http);
    $status = $find($check->blocking(), 'storage_protected')->status->value;
    assertSame([], array_values(array_diff(scandir($root . '/storage'), ['.', '..'])), 'probe file left behind');
    return $status;
};

return [
    'PHP version' => function (): void {
        assertSame(CheckStatus::Error, SystemCheck::phpVersion('8.3.30')->status);
        assertSame(CheckStatus::Ok, SystemCheck::phpVersion('8.4.0')->status);
        assertSame(CheckStatus::Ok, SystemCheck::phpVersion('9.0.1')->status);
    },

    'missing extensions are named' => function (): void {
        assertSame(CheckStatus::Ok, SystemCheck::extensions(fn (): bool => true)->status);
        $result = SystemCheck::extensions(fn (string $name): bool => !in_array($name, ['curl', 'mbstring'], true));
        assertSame(CheckStatus::Error, $result->status);
        assertSame(['names' => 'curl, mbstring'], $result->params);
    },

    'a directory that is missing or read-only blocks' => fn () => $withRoot(
        function (string $root) use ($find, $notFound): void {
            $check = new SystemCheck($root, '', 'https://example.org', $notFound);
            assertSame(false, SystemCheck::hasError($check->blocking()));
            rmdir($root . '/config');
            chmod($root . '/storage', 0500);
            $results = $check->blocking();
            assertSame(true, SystemCheck::hasError($results));
            assertSame(CheckStatus::Error, $find($results, 'config_writable')->status);
            // The superuser may write everywhere.
            if (!is_writable($root . '/storage')) {
                assertSame(CheckStatus::Error, $find($results, 'storage_writable')->status);
                assertSame(CheckStatus::Warning, $find($results, 'storage_protected')->status);
            }
        },
    ),

    'storage counts as protected only with 403 or 404' => fn () => $withRoot(function (string $root) use ($protection, $server): void {
        foreach ([403 => 'ok', 404 => 'ok', 200 => 'warning', 302 => 'warning', 401 => 'warning', 500 => 'warning'] as $status => $expected) {
            assertSame($expected, $protection($root, '', $server($status, 'page')), "$status");
        }
        assertSame('warning', $protection($root, '', fn (): ?array => null));
    }),

    'a refusal proves nothing when the application does not answer either' => fn () => $withRoot(
        function (string $root) use ($protection): void {
            foreach ([403, 404] as $status) {
                assertSame('warning', $protection($root, '', fn (): array => ['status' => $status, 'body' => '']));
            }
        },
    ),

    'a storage file that can be downloaded blocks' => fn () => $withRoot(function (string $root) use ($protection): void {
        // Behaves like a web server whose web root is the project folder.
        $http = static function (string $url) use ($root): array {
            $file = $root . substr($url, strlen('https://example.org/my%20site'));
            return is_file($file)
                ? ['status' => 200, 'body' => file_get_contents($file)]
                : ['status' => 404, 'body' => ''];
        };
        assertSame('error', $protection($root, '/my site', $http));
        assertSame('error', $protection($root, '/my site/public', $http), 'parent of public/');
    }),

    'own requests are marked as such and brief' => fn () => $withRoot(
        function (string $root) use ($server): void {
            $calls = [];
            $http = static function (string $url, int $timeout, bool $isOwnServer) use (&$calls, $server): array {
                $calls[] = [preg_replace('/probe-[0-9a-f]{16}/', 'probe', $url), $timeout, $isOwnServer];
                return $server(404)($url);
            };
            (new SystemCheck($root, '/public', 'https://example.org', $http))->all();
            assertSame([
                ['https://example.org/public/storage/probe.txt', 3, true],
                ['https://example.org/storage/probe.txt', 3, true],
                ['https://example.org/public/index.php?r=/install/ping', 3, true],
                ['https://example.com', 5, false],
                ['https://example.org/public/install/ping', 3, true],
            ], $calls);
        },
    ),

    'an own address that does not answer is asked only once' => fn () => $withRoot(function (string $root) use ($find): void {
        $urls = [];
        $http = static function (string $url) use (&$urls): ?array {
            $urls[] = $url;
            return null;
        };
        $results = (new SystemCheck($root, '/public', 'http://example.org', $http))->all();
        assertSame(2, count($urls));
        assertSame(false, SystemCheck::hasError($results));
        assertSame(CheckStatus::Warning, $find($results, 'outgoing')->status);
        assertSame('fallback', $find($results, 'pretty_urls')->textKey);
    }),

    'an unknown own address is never requested' => fn () => $withRoot(function (string $root) use ($find): void {
        $http = static fn (string $url): array => $url === SystemCheck::OUTGOING_URL
            ? ['status' => 200, 'body' => '']
            : throw new LogicException($url);
        $results = (new SystemCheck($root, '', null, $http))->all();
        assertSame(CheckStatus::Warning, $find($results, 'storage_protected')->status);
        assertSame(CheckStatus::Ok, $find($results, 'outgoing')->status);
    }),

    'pretty URLs need exactly the expected answer' => fn () => $withRoot(function (string $root): void {
        $isPretty = static fn (int $status, string $body): bool =>
            (new SystemCheck($root, '', 'http://example.org', fn (): array => ['status' => $status, 'body' => $body]))->hasPrettyUrls();
        assertSame(true, $isPretty(200, SystemCheck::PING_ANSWER . "\n"));
        assertSame(false, $isPretty(200, '<html>' . SystemCheck::PING_ANSWER));
        assertSame(false, $isPretty(404, SystemCheck::PING_ANSWER));
    }),

    'every result has a text in the language files' => fn () => $withRoot(function (string $root): void {
        $answers = [null, ['status' => 404, 'body' => ''], ['status' => 200, 'body' => SystemCheck::PING_ANSWER]];
        foreach ($answers as $answer) {
            foreach ((new SystemCheck($root, '', 'http://example.org', fn (): ?array => $answer))->all() as $result) {
                foreach (['label', $result->textKey] as $key) {
                    $key = "install.check.{$result->name}.{$key}";
                    assertTrue(t($key) !== $key, "missing text: {$key}");
                }
            }
        }
    }),
];
