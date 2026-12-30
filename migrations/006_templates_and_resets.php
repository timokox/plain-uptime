<?php

declare(strict_types=1);

use App\Core\Db;

// templates: JSON with the texts an operator has changed, see App\Notify\TemplateForm.
// password_resets: a request has only an address until the cron job creates the token. Of the token,
// only a hash is stored. password_proof ends the token as soon as the password changes.
return static function (Db $db): void {
    $db->run("ALTER TABLE notification_channels ADD COLUMN templates TEXT NOT NULL DEFAULT '{}'");
    $db->run(
        'CREATE TABLE password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL COLLATE NOCASE,
            created_at INTEGER NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            sent_at INTEGER,
            user_id INTEGER REFERENCES users (id) ON DELETE CASCADE,
            token_hash TEXT UNIQUE,
            password_proof TEXT,
            expires_at INTEGER
        )'
    );
    $db->run('CREATE INDEX password_resets_user_id ON password_resets (user_id)');
};
