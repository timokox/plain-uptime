<?php

declare(strict_types=1);

use App\Core\Db;

// duration_ms and the counts stay empty when a run was aborted. remaining: due monitors without a check.
return static function (Db $db): void {
    $db->run(
        'CREATE TABLE cron_runs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            started_at INTEGER NOT NULL,
            source TEXT NOT NULL,
            duration_ms INTEGER,
            checked INTEGER,
            remaining INTEGER
        )'
    );
};
