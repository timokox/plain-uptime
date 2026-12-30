<?php

declare(strict_types=1);

// Runs the cron job by web address, for hosts without command line cron jobs: cron.php?token=...
// The token is cron_token in config/config.php.

// Same rule as in index.php: only syntax that older versions can read before this check.
if (PHP_VERSION_ID < 80400) {
    http_response_code(500);
    exit('PHP 8.4 or newer is required.');
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Checks\TimeBudget;
use App\Core\Config;
use App\Core\HttpException;
use App\Repos\CronRunRepo;

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$token = $_GET['token'] ?? null;
$expected = Config::get('cron_token');
if (!is_string($expected) || $expected === '' || !is_string($token) || !hash_equals($expected, $token)) {
    http_response_code(403);
    exit("Forbidden\n");
}

// Services that call this address may hang up early.
ignore_user_abort(true);

try {
    $budget = TimeBudget::forWeb((int) ini_get('max_execution_time'));
    $summary = (require dirname(__DIR__) . '/app/cron.php')(CronRunRepo::SOURCE_WEB, $budget);
    echo $summary === null ? 'Busy' : "OK {$summary->checked}/" . ($summary->checked + $summary->remaining), "\n";
} catch (HttpException $exception) {
    http_response_code($exception->status);
    echo $exception->getMessage(), "\n";
}
