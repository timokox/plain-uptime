<?php

declare(strict_types=1);

// Usage: php bin/cron.php
// Checks all monitors that are due. Meant for a cron job that runs every minute. Prints nothing when it
// succeeds, unless started by hand, because many hosts send every output by e-mail.

use App\Core\Config;
use App\Core\HttpException;
use App\Repos\CronRunRepo;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

// The command line often runs another PHP version than the website.
if (PHP_VERSION_ID < 80400) {
    fwrite(STDERR, 'PHP 8.4 or newer is required, this is PHP ' . PHP_VERSION . '.' . PHP_EOL);
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$fail = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};

if (!Config::get('installed')) {
    $fail('Not installed yet. Open the address of this installation in a browser first.');
}

// Files created here have to stay usable for the website.
$database = Config::get('root') . '/storage/' . Config::get('database');
$isRoot = function_exists('posix_geteuid') && posix_geteuid() === 0;
if (!is_writable($database) || ($isRoot && fileowner($database) !== 0)) {
    $fail('The cron job has to run as the same user as the website, the owner of the files in storage/.');
}

try {
    $summary = (require dirname(__DIR__) . '/app/cron.php')(CronRunRepo::SOURCE_CLI, (int) Config::get('cron_seconds'));
} catch (HttpException $exception) {
    $fail($exception->getMessage());
}

if (stream_isatty(STDOUT)) {
    echo $summary === null
        ? 'Another run is still busy.'
        : "Checked: {$summary->checked}, left for the next run: {$summary->remaining}", PHP_EOL;
}
