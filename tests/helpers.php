<?php

declare(strict_types=1);

use App\Core\Db;
use App\Core\Lock;
use App\Core\Migrator;
use App\Core\Session;

/** Stands in for app_key. */
const TEST_KEY = '0123456789abcdef0123456789abcdef';

/** Calls $test with a new directory and removes it with everything in it afterwards. */
function withTempDir(callable $test): void
{
    $directory = sys_get_temp_dir() . '/test-' . bin2hex(random_bytes(6));
    mkdir($directory, 0700);
    try {
        $test($directory);
    } finally {
        removeTree($directory);
    }
}

function removeTree(string $directory): void
{
    chmod($directory, 0700);
    foreach (array_diff(scandir($directory), ['.', '..']) as $name) {
        $path = "{$directory}/{$name}";
        is_dir($path) ? removeTree($path) : unlink($path);
    }
    rmdir($directory);
}

/** Calls $test with a new session whose file is stored in a temporary directory. */
function withSession(callable $test): void
{
    withTempDir(function (string $directory) use ($test): void {
        ini_set('session.save_path', $directory);
        session_id(session_create_id());
        try {
            $test(new Session('', false));
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            $_SESSION = [];
        }
    });
}

/** Calls $test with an in-memory database that has the real schema. */
function withMigratedDb(callable $test): void
{
    withTempDir(function (string $directory) use ($test): void {
        $db = Db::open(':memory:');
        (new Migrator($db, dirname(__DIR__) . '/migrations', new Lock($directory, 'migrate')))->run(1_000);
        $test($db);
    });
}

/** Address of tests/fixtures/target.php. Skips the test when it does not run. */
function testTarget(string $path): string
{
    static $isRunning = null;
    $isRunning ??= @fsockopen('127.0.0.1', 8199, timeout: 1) !== false;

    return $isRunning
        ? 'http://127.0.0.1:8199' . $path
        : throw new SkippedTest('start: PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8199 tests/fixtures/target.php');
}
