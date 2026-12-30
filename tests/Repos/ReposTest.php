<?php

declare(strict_types=1);

use App\Core\Db;
use App\Repos\SettingsRepo;
use App\Repos\UserRepo;

return [
    'a setting is created and replaced' => fn () => withMigratedDb(function (Db $db): void {
        $settings = new SettingsRepo($db);
        $settings->set('journal_mode', 'delete');
        $settings->set('journal_mode', 'wal');
        assertSame([['name' => 'journal_mode', 'value' => 'wal']], $db->all('SELECT name, value FROM settings'));
    }),

    'a user is created' => fn () => withMigratedDb(function (Db $db): void {
        assertSame(1, (new UserRepo($db))->create('admin', 'a@example.org', 'hash', UserRepo::ROLE_ADMIN, 'en', 5));
        assertSame(
            ['id' => 1, 'username' => 'admin', 'email' => 'a@example.org', 'password_hash' => 'hash',
                'role' => 'admin', 'locale' => 'en', 'timezone' => 'UTC', 'created_at' => 5],
            $db->one('SELECT * FROM users'),
        );
    }),

    'a user is found and changed' => fn () => withMigratedDb(function (Db $db): void {
        $users = new UserRepo($db);
        $users->create('admin', 'a@example.org', 'hash', UserRepo::ROLE_ADMIN, 'en', 5);
        assertSame(1, $users->findByUsername('Admin')['id']);
        assertSame(null, $users->findByUsername('nobody'));
        assertSame(null, $users->find(2));
        assertSame('hash', $users->anyPasswordHash());
        assertSame(1, $users->firstAdmin()['id']);
        $users->setPreferences(1, 'de', 'Europe/Berlin');
        $users->setPasswordHash(1, 'new');
        $user = $users->find(1);
        assertSame(['de', 'Europe/Berlin', 'new'], [$user['locale'], $user['timezone'], $user['password_hash']]);
    }),
];
