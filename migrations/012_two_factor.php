<?php

declare(strict_types=1);

use App\Core\Db;

/**
 * Second factor for the login. Tables of their own, because the login has to work before this
 * migration has run.
 */
return static function (Db $db): void {
    // last_step is the time step of the last accepted code, so that no code works twice.
    $db->run(
        'CREATE TABLE two_factor (
            user_id INTEGER PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
            secret_enc TEXT NOT NULL,
            last_step INTEGER NOT NULL,
            enabled_at INTEGER NOT NULL
        )'
    );
    $db->run(
        'CREATE TABLE recovery_codes (
            user_id INTEGER NOT NULL REFERENCES two_factor (user_id) ON DELETE CASCADE,
            code_hash TEXT NOT NULL,
            PRIMARY KEY (user_id, code_hash)
        )'
    );
};
