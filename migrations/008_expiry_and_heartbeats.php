<?php

declare(strict_types=1);

use App\Core\Db;

// heartbeat_token: secret part of the address that a monitor waits for, empty for all monitors that check
// something themselves. Their next_check_at is the time by which the next call has to arrive.
// expires_at: end of the certificate seen last. warned_expires_at: the same for the last one with a warning.
// outbox.incident_id is empty for messages that are not about an outage. SQLite cannot change a column, so
// the table is built again. Its counter moves along, because receivers recognise messages by their ID.
return static function (Db $db): void {
    $db->run('ALTER TABLE monitors ADD COLUMN heartbeat_token TEXT');
    $db->run('ALTER TABLE monitors ADD COLUMN last_ping_at INTEGER');
    $db->run('ALTER TABLE monitors ADD COLUMN expires_at INTEGER');
    $db->run('ALTER TABLE monitors ADD COLUMN warned_expires_at INTEGER');
    $db->run('CREATE UNIQUE INDEX monitors_heartbeat_token ON monitors (heartbeat_token)');

    $db->run(
        "CREATE TABLE outbox_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            channel_id INTEGER NOT NULL REFERENCES notification_channels (id) ON DELETE CASCADE,
            monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
            incident_id INTEGER REFERENCES incidents (id) ON DELETE CASCADE,
            event TEXT NOT NULL,
            sequence INTEGER NOT NULL DEFAULT 0,
            payload TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'pending',
            attempts INTEGER NOT NULL DEFAULT 0,
            next_attempt_at INTEGER NOT NULL,
            error TEXT,
            error_detail TEXT,
            created_at INTEGER NOT NULL,
            sent_at INTEGER
        )"
    );
    $columns = 'id, channel_id, monitor_id, incident_id, event, sequence, payload, status, attempts,
        next_attempt_at, error, error_detail, created_at, sent_at';
    $db->run("INSERT INTO outbox_new ({$columns}) SELECT {$columns} FROM outbox");
    $db->run("DELETE FROM sqlite_sequence WHERE name = 'outbox_new'");
    $db->run("INSERT INTO sqlite_sequence (name, seq) SELECT 'outbox_new', seq FROM sqlite_sequence WHERE name = 'outbox'");
    $db->run('DROP TABLE outbox');
    $db->run('ALTER TABLE outbox_new RENAME TO outbox');
    $db->run('CREATE UNIQUE INDEX outbox_message ON outbox (channel_id, incident_id, event, sequence)');
    $db->run('CREATE INDEX outbox_status_next_attempt_at ON outbox (status, next_attempt_at)');
    $db->run('CREATE INDEX outbox_monitor_id ON outbox (monitor_id)');
    $db->run('CREATE INDEX outbox_incident_id ON outbox (incident_id)');
};
