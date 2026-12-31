<?php

declare(strict_types=1);

use App\Core\Db;

// Results of all checks within an hour or a day (UTC). Response times count only successful checks and are
// empty when there was none. group_name: free text, empty without a group.
return static function (Db $db): void {
    foreach (['stats_hourly' => 'hour_start', 'stats_daily' => 'day_start'] as $table => $start) {
        $db->run(
            "CREATE TABLE {$table} (
                monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
                {$start} INTEGER NOT NULL,
                checks INTEGER NOT NULL,
                successes INTEGER NOT NULL,
                response_count INTEGER NOT NULL,
                response_sum INTEGER NOT NULL,
                response_min INTEGER,
                response_max INTEGER,
                PRIMARY KEY (monitor_id, {$start})
            )"
        );
    }
    $db->run('CREATE INDEX stats_hourly_hour_start ON stats_hourly (hour_start)');
    $db->run("ALTER TABLE monitors ADD COLUMN group_name TEXT NOT NULL DEFAULT ''");
};
