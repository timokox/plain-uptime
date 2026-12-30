<?php

declare(strict_types=1);

use App\Core\Db;

// end_reason: "recovered", "paused" or "changed". The unique index allows one open incident per monitor.
return static function (Db $db): void {
    $db->run('ALTER TABLE incidents ADD COLUMN end_reason TEXT');
    $db->run('CREATE UNIQUE INDEX incidents_open ON incidents (monitor_id) WHERE ended_at IS NULL');
    $db->run('CREATE INDEX incidents_started_at ON incidents (started_at)');
};
