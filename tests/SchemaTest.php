<?php

declare(strict_types=1);

use App\Core\Db;

$user = [
    'username' => 'admin', 'email' => 'admin@example.org', 'password_hash' => 'x',
    'role' => 'admin', 'locale' => 'en', 'created_at' => 1,
];
$monitor = ['name' => 'Site', 'type' => 'http', 'target' => 'https://example.org', 'next_check_at' => 1, 'created_at' => 1];

return [
    'creates all tables and the indexes for large tables' => fn () => withMigratedDb(function (Db $db): void {
        $names = static fn (string $type): array => array_column($db->all(
            "SELECT name FROM sqlite_master WHERE type = :type AND name NOT LIKE 'sqlite_%' ORDER BY name",
            ['type' => $type],
        ), 'name');
        assertSame(['checks', 'cron_runs', 'incidents', 'login_attempts', 'migrations', 'monitor_channels', 'monitors', 'notification_channels', 'outbox', 'password_resets', 'settings', 'stats_daily', 'stats_hourly', 'users'], $names('table'));
        assertSame(
            [
                'checks_monitor_id_checked_at', 'incidents_monitor_id_started_at', 'incidents_open', 'incidents_started_at',
                'login_attempts_attempted_at', 'login_attempts_bucket_attempted_at', 'monitor_channels_channel_id',
                'monitors_next_check_at', 'outbox_incident_id', 'outbox_message', 'outbox_monitor_id', 'outbox_status_next_attempt_at',
                'password_resets_user_id', 'stats_hourly_hour_start',
            ],
            $names('index'),
        );
    }),

    'user names are unique regardless of case' => fn () => withMigratedDb(function (Db $db) use ($user): void {
        $db->insert('users', $user);
        $db->insert('users', ['username' => 'second'] + $user);
        assertThrows(PDOException::class, fn () => $db->insert('users', ['username' => 'Admin'] + $user));
    }),

    'a new monitor starts as pending with defaults' => fn () => withMigratedDb(function (Db $db) use ($monitor): void {
        $db->insert('monitors', $monitor);
        assertSame(
            ['state' => 'pending', 'settings' => '{}', 'consecutive_failures' => 0, 'confirm_failures' => 2],
            $db->one('SELECT state, settings, consecutive_failures, confirm_failures FROM monitors'),
        );
    }),

    'checks and incidents need a monitor and disappear with it' => fn () => withMigratedDb(
        function (Db $db) use ($monitor): void {
            $check = ['monitor_id' => 1, 'checked_at' => 1, 'is_ok' => 1];
            $incident = ['monitor_id' => 1, 'started_at' => 1, 'cause' => 'timeout'];
            assertThrows(PDOException::class, fn () => $db->insert('checks', $check));
            assertThrows(PDOException::class, fn () => $db->insert('incidents', $incident));

            assertSame(1, $db->insert('monitors', $monitor));
            $db->insert('checks', $check);
            $db->insert('incidents', $incident);
            $db->run('DELETE FROM monitors WHERE id = :id', ['id' => 1]);
            assertSame(0, $db->value('SELECT COUNT(*) FROM checks'));
            assertSame(0, $db->value('SELECT COUNT(*) FROM incidents'));
        },
    ),

    'required columns reject null' => fn () => withMigratedDb(function (Db $db) use ($user, $monitor): void {
        foreach (array_keys($user) as $column) {
            assertThrows(PDOException::class, fn () => $db->insert('users', [$column => null] + $user));
        }
        foreach (array_keys($monitor) as $column) {
            assertThrows(PDOException::class, fn () => $db->insert('monitors', [$column => null] + $monitor));
        }
        assertThrows(PDOException::class, fn () => $db->insert('settings', ['name' => 'a', 'value' => null]));
    }),
];
