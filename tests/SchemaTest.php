<?php

declare(strict_types=1);

use App\Core\Db;
use App\Core\Lock;
use App\Core\Migrator;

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
        assertSame(['checks', 'cron_runs', 'incidents', 'login_attempts', 'maintenance_groups', 'maintenance_monitors', 'maintenance_windows', 'migrations', 'monitor_channels', 'monitors', 'notification_channels', 'outbox', 'password_resets', 'recovery_codes', 'settings', 'stats_daily', 'stats_hourly', 'status_message_updates', 'status_messages', 'status_page_monitors', 'status_pages', 'two_factor', 'users'], $names('table'));
        assertSame(
            [
                'checks_monitor_id_checked_at', 'incidents_monitor_id_started_at', 'incidents_open', 'incidents_started_at',
                'login_attempts_attempted_at', 'login_attempts_bucket_attempted_at', 'maintenance_monitors_monitor_id', 'monitor_channels_channel_id',
                'monitors_heartbeat_token', 'monitors_next_check_at', 'outbox_incident_id', 'outbox_message', 'outbox_monitor_id', 'outbox_status_next_attempt_at',
                'password_resets_user_id', 'stats_hourly_hour_start', 'status_message_updates_status_message_id', 'status_messages_status_page_id', 'status_page_monitors_monitor_id', 'status_pages_slug',
            ],
            $names('index'),
        );
    }),

    'the outbox keeps its messages and its counter when it is rebuilt' => fn () => withTempDir(function (string $directory) use ($monitor): void {
        $source = dirname(__DIR__) . '/migrations';
        $isOld = static fn (string $name): bool => preg_match('/\A00[1-7]_/', $name) === 1;
        foreach (array_filter(scandir($source), $isOld) as $name) {
            copy("{$source}/{$name}", "{$directory}/{$name}");
        }
        $db = Db::open("{$directory}/data.sqlite");
        $migrator = new Migrator($db, $directory, new Lock($directory, 'migrate'));
        $migrator->run(1);
        $db->insert('monitors', $monitor);
        $db->insert('incidents', ['monitor_id' => 1, 'started_at' => 1, 'cause' => 'timeout']);
        $channel = addTestChannel($db, [1]);
        $message = ['channel_id' => $channel, 'monitor_id' => 1, 'incident_id' => 1, 'payload' => '{"a":"ä"}', 'next_attempt_at' => 5, 'created_at' => 4];
        $db->insert('outbox', [...$message, 'id' => 7, 'event' => 'monitor.down', 'status' => 'sent', 'attempts' => 2, 'sent_at' => 6]);
        $db->insert('outbox', [...$message, 'id' => 9, 'event' => 'monitor.up', 'error' => 'timeout', 'error_detail' => 'x']);
        $db->insert('outbox', [...$message, 'id' => 40, 'event' => 'monitor.reminder', 'sequence' => 60]);
        $db->run('DELETE FROM outbox WHERE id = 40');
        $rows = $db->all('SELECT * FROM outbox ORDER BY id');

        copy("{$source}/008_expiry_and_heartbeats.php", "{$directory}/008_expiry_and_heartbeats.php");
        assertSame(['008_expiry_and_heartbeats'], $migrator->run(2));

        assertSame($rows, $db->all('SELECT * FROM outbox ORDER BY id'));
        assertThrows(PDOException::class, fn () => $db->insert('outbox', [...$message, 'event' => 'monitor.down']));
        assertSame(41, $db->insert('outbox', [...$message, 'incident_id' => null, 'event' => 'monitor.expiring']), 'no ID is used twice');
        assertSame([null, null], array_values($db->one('SELECT heartbeat_token, expires_at FROM monitors')));
        $db->run('DELETE FROM incidents');
        assertSame([41], array_column($db->all('SELECT id FROM outbox'), 'id'));
        $db->run('DELETE FROM monitors');
        assertSame(0, $db->value('SELECT COUNT(*) FROM outbox'));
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
