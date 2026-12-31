<?php

declare(strict_types=1);

use App\Core\Db;

/** Public status pages and the monitors they show. */
return static function (Db $db): void {
    // revision counts the changes, so that nobody gets a stored copy from before the last one.
    $db->run(
        'CREATE TABLE status_pages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL,
            title TEXT NOT NULL,
            locale TEXT NOT NULL,
            timezone TEXT NOT NULL,
            is_indexed INTEGER NOT NULL DEFAULT 0,
            revision INTEGER NOT NULL DEFAULT 1,
            created_at INTEGER NOT NULL
        )'
    );
    $db->run('CREATE UNIQUE INDEX status_pages_slug ON status_pages (slug)');

    // The name of a monitor is often its domain, so every page has names of its own.
    $db->run(
        'CREATE TABLE status_page_monitors (
            status_page_id INTEGER NOT NULL REFERENCES status_pages (id) ON DELETE CASCADE,
            monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
            public_name TEXT NOT NULL,
            position INTEGER NOT NULL,
            PRIMARY KEY (status_page_id, monitor_id)
        )'
    );
    $db->run('CREATE INDEX status_page_monitors_monitor_id ON status_page_monitors (monitor_id)');
};
