<?php

declare(strict_types=1);

use App\Core\Db;

// All times are Unix seconds in UTC. Allowed values of text columns such as state are defined in PHP.
return static function (Db $db): void {
    $db->run(
        "CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL COLLATE NOCASE UNIQUE,
            email TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL,
            locale TEXT NOT NULL,
            timezone TEXT NOT NULL DEFAULT 'UTC',
            created_at INTEGER NOT NULL
        )"
    );

    $db->run('CREATE TABLE settings (name TEXT PRIMARY KEY NOT NULL, value TEXT NOT NULL)');

    // target is the URL or host to check. settings holds JSON with everything that depends on the type,
    // for HTTP the method, expected status codes, redirects, headers and authentication.
    // first_failed_at is the start of the current series of failures and becomes the start of the incident.
    $db->run(
        "CREATE TABLE monitors (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            type TEXT NOT NULL,
            target TEXT NOT NULL,
            settings TEXT NOT NULL DEFAULT '{}',
            interval_seconds INTEGER NOT NULL DEFAULT 300,
            timeout_seconds INTEGER NOT NULL DEFAULT 10,
            confirm_failures INTEGER NOT NULL DEFAULT 2,
            state TEXT NOT NULL DEFAULT 'pending',
            state_changed_at INTEGER,
            consecutive_failures INTEGER NOT NULL DEFAULT 0,
            first_failed_at INTEGER,
            last_checked_at INTEGER,
            next_check_at INTEGER NOT NULL,
            created_at INTEGER NOT NULL
        )"
    );
    $db->run('CREATE INDEX monitors_next_check_at ON monitors (next_check_at)');

    // error is a short key such as "timeout", detail the readable text for administrators.
    $db->run(
        'CREATE TABLE checks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
            checked_at INTEGER NOT NULL,
            is_ok INTEGER NOT NULL,
            response_ms INTEGER,
            connect_ms INTEGER,
            tls_ms INTEGER,
            status_code INTEGER,
            error TEXT,
            detail TEXT
        )'
    );
    $db->run('CREATE INDEX checks_monitor_id_checked_at ON checks (monitor_id, checked_at)');

    // ended_at is empty while the incident is open.
    $db->run(
        'CREATE TABLE incidents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
            started_at INTEGER NOT NULL,
            ended_at INTEGER,
            cause TEXT NOT NULL,
            detail TEXT
        )'
    );
    $db->run('CREATE INDEX incidents_monitor_id_started_at ON incidents (monitor_id, started_at)');
};
