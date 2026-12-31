<?php

declare(strict_types=1);

use App\Core\Db;

/** Planned work: when it takes place and for which monitors. */
return static function (Db $db): void {
    // Set when a result is stored and never changed later: windows do not work backwards.
    $db->run('ALTER TABLE checks ADD COLUMN in_maintenance INTEGER NOT NULL DEFAULT 0');

    // starts_at and ends_at belong to a single window. All others have a start (minutes since midnight in
    // their time zone) and a duration, and depending on repetition weekdays (such as "1,5", Monday is 1) or a
    // day of the month.
    $db->run(
        'CREATE TABLE maintenance_windows (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            repetition TEXT NOT NULL,
            timezone TEXT NOT NULL,
            starts_at INTEGER,
            ends_at INTEGER,
            start_minute INTEGER,
            duration_minutes INTEGER,
            weekdays TEXT,
            month_day INTEGER,
            is_announced INTEGER NOT NULL DEFAULT 1,
            created_at INTEGER NOT NULL
        )'
    );
    $db->run(
        'CREATE TABLE maintenance_monitors (
            maintenance_window_id INTEGER NOT NULL REFERENCES maintenance_windows (id) ON DELETE CASCADE,
            monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
            PRIMARY KEY (maintenance_window_id, monitor_id)
        )'
    );
    $db->run('CREATE INDEX maintenance_monitors_monitor_id ON maintenance_monitors (monitor_id)');

    // Names as in monitors.group_name. A group exists only as long as a monitor has its name.
    $db->run(
        'CREATE TABLE maintenance_groups (
            maintenance_window_id INTEGER NOT NULL REFERENCES maintenance_windows (id) ON DELETE CASCADE,
            group_name TEXT NOT NULL,
            PRIMARY KEY (maintenance_window_id, group_name)
        )'
    );
};
