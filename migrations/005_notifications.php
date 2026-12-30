<?php

declare(strict_types=1);

use App\Core\Db;

// settings_enc: encrypted JSON, see App\Notify\ChannelStore. error: short key, error_detail: readable text.
// outbox: status is "pending", "sent" or "failed". sequence counts reminders, all other events have 0.
return static function (Db $db): void {
    $db->run(
        'CREATE TABLE notification_channels (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type TEXT NOT NULL,
            name TEXT NOT NULL,
            settings_enc TEXT NOT NULL,
            locale TEXT NOT NULL,
            timezone TEXT NOT NULL,
            is_enabled INTEGER NOT NULL DEFAULT 1,
            is_default INTEGER NOT NULL DEFAULT 0,
            last_success_at INTEGER,
            error TEXT,
            error_detail TEXT,
            created_at INTEGER NOT NULL
        )'
    );
    $db->run(
        'CREATE TABLE monitor_channels (
            monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
            channel_id INTEGER NOT NULL REFERENCES notification_channels (id) ON DELETE CASCADE,
            PRIMARY KEY (monitor_id, channel_id)
        )'
    );
    $db->run('CREATE INDEX monitor_channels_channel_id ON monitor_channels (channel_id)');
    $db->run(
        "CREATE TABLE outbox (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            channel_id INTEGER NOT NULL REFERENCES notification_channels (id) ON DELETE CASCADE,
            monitor_id INTEGER NOT NULL REFERENCES monitors (id) ON DELETE CASCADE,
            incident_id INTEGER NOT NULL REFERENCES incidents (id) ON DELETE CASCADE,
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
    $db->run('CREATE UNIQUE INDEX outbox_message ON outbox (channel_id, incident_id, event, sequence)');
    $db->run('CREATE INDEX outbox_status_next_attempt_at ON outbox (status, next_attempt_at)');
    // Deleting a monitor or its incidents looks for these.
    $db->run('CREATE INDEX outbox_monitor_id ON outbox (monitor_id)');
    $db->run('CREATE INDEX outbox_incident_id ON outbox (incident_id)');
    // Null: no reminders during a lasting outage.
    $db->run('ALTER TABLE monitors ADD COLUMN reminder_seconds INTEGER');
};
