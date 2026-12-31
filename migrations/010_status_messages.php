<?php

declare(strict_types=1);

use App\Core\Db;

/** Messages on status pages, and an optional password, colour and logo for each page. */
return static function (Db $db): void {
    // logo is the name of a file in storage/logos/.
    $db->run('ALTER TABLE status_pages ADD COLUMN password_hash TEXT');
    $db->run('ALTER TABLE status_pages ADD COLUMN accent TEXT');
    $db->run('ALTER TABLE status_pages ADD COLUMN logo TEXT');

    // resolved_at is empty while the message is open.
    $db->run(
        'CREATE TABLE status_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            status_page_id INTEGER NOT NULL REFERENCES status_pages (id) ON DELETE CASCADE,
            title TEXT NOT NULL,
            created_at INTEGER NOT NULL,
            resolved_at INTEGER
        )'
    );
    $db->run('CREATE INDEX status_messages_status_page_id ON status_messages (status_page_id, created_at)');

    $db->run(
        'CREATE TABLE status_message_updates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            status_message_id INTEGER NOT NULL REFERENCES status_messages (id) ON DELETE CASCADE,
            stage TEXT NOT NULL,
            body TEXT NOT NULL,
            created_at INTEGER NOT NULL
        )'
    );
    $db->run('CREATE INDEX status_message_updates_status_message_id ON status_message_updates (status_message_id)');
};
