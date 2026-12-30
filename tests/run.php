<?php

declare(strict_types=1);

// Usage: php tests/run.php          all tests
//        php tests/run.php Core     only tests/Core/
//
// Network tests are skipped unless their target runs:
//        PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8199 tests/fixtures/target.php

use App\Core\Config;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/assertions.php';
require_once __DIR__ . '/helpers.php';

/**
 * Runs all *Test.php files below $testsDir and returns the exit code.
 *
 * @param callable(string): void $print receives one line at a time
 */
function runTests(string $testsDir, ?string $area, callable $print): int
{
    $directory = $area === null ? $testsDir : $testsDir . '/' . $area;
    if (!is_dir($directory)) {
        $print("Unknown test area: {$area}");
        return 1;
    }

    $passed = 0;
    $failed = 0;
    $skipped = 0;
    foreach (findTestFiles($directory) as $file) {
        $label = substr($file, strlen($testsDir) + 1, -strlen('.php'));
        foreach (loadTests($file) as $description => $test) {
            try {
                $error = runTest($test);
            } catch (SkippedTest $reason) {
                $skipped++;
                $print("skip  {$label}: {$description} ({$reason->getMessage()})");
                continue;
            }
            $error === null ? $passed++ : $failed++;
            $print(($error === null ? 'ok    ' : 'FAIL  ') . "{$label}: {$description}");
            if ($error !== null) {
                $print("      {$error}");
            }
        }
    }

    if ($passed + $failed + $skipped === 0) {
        $print('No tests found.');
        return 1;
    }

    $print("{$passed} passed, {$failed} failed" . ($skipped === 0 ? '' : ", {$skipped} skipped"));
    return $failed === 0 ? 0 : 1;
}

/** @return list<string> */
function findTestFiles(string $directory): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
        if (str_ends_with($file->getFilename(), 'Test.php')) {
            $files[] = $file->getPathname();
        }
    }
    sort($files);

    return $files;
}

/**
 * A file that cannot be loaded becomes a failing test instead of stopping the run.
 *
 * @return array<string, callable>
 */
function loadTests(string $file): array
{
    try {
        $tests = require $file;
        if (!is_array($tests)) {
            throw new UnexpectedValueException('Test file must return an array');
        }
        return $tests;
    } catch (Throwable $exception) {
        return ['load file' => static fn () => throw $exception];
    }
}

/** Returns null on success, otherwise a description of the failure. */
function runTest(callable $test): ?string
{
    try {
        // Settings changed by one test must not reach the next one.
        Config::load(dirname(__DIR__), isLocalFileIgnored: true);
        $test();
        return null;
    } catch (SkippedTest $reason) {
        throw $reason;
    } catch (Throwable $exception) {
        return sprintf(
            '%s: %s (%s:%d)',
            $exception::class,
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
        );
    }
}

// Stricter than in production: a deprecation fails the test that causes it.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

exit(runTests(__DIR__, $argv[1] ?? null, static function (string $line): void {
    // Unlike echo, this does not count as page output, so tests can still start sessions.
    fwrite(STDOUT, $line . PHP_EOL);
}));
