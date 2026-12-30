<?php

declare(strict_types=1);

// Usage: php bin/migrate.php
// Brings the database up to date after new files have been uploaded.

use App\Core\Config;
use App\Core\Db;
use App\Core\Lock;
use App\Core\Migrator;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

// The command line often runs another PHP version than the website.
if (PHP_VERSION_ID < 80400) {
    fwrite(STDERR, 'PHP 8.4 or newer is required, this is PHP ' . PHP_VERSION . '.' . PHP_EOL);
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

if (!Config::get('installed')) {
    fwrite(STDERR, 'Not installed yet. Open the address of this installation in a browser first.' . PHP_EOL);
    exit(1);
}

$storage = Config::get('root') . '/storage';
$database = $storage . '/' . Config::get('database');
if (!is_file($database)) {
    // Opening it would silently create an empty database.
    fwrite(STDERR, "Database file not found: {$database}" . PHP_EOL);
    exit(1);
}

$migrator = new Migrator(
    Db::open($database),
    Config::get('root') . '/migrations',
    new Lock($storage . '/locks', 'migrate'),
);
$applied = $migrator->run(time());

echo $applied === [] ? 'The database is up to date.' : 'Applied: ' . implode(', ', $applied), PHP_EOL;
