<?php

declare(strict_types=1);

use App\Core\Db;

// bucket is a keyed hash of what is counted, such as an address, so neither addresses nor names are stored.
return static function (Db $db): void {
    $db->run(
        'CREATE TABLE login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            bucket TEXT NOT NULL,
            attempted_at INTEGER NOT NULL
        )'
    );
    $db->run('CREATE INDEX login_attempts_bucket_attempted_at ON login_attempts (bucket, attempted_at)');
    $db->run('CREATE INDEX login_attempts_attempted_at ON login_attempts (attempted_at)');
};
