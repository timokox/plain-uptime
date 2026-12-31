<?php

declare(strict_types=1);

use App\Checks\Credentials;
use App\Checks\CredentialStore;
use App\Core\Crypto;
use App\Core\Db;
use App\Repos\MonitorRepo;

$values = [
    'name' => 'Shop',
    'target' => 'https://example.org/',
    'interval_seconds' => 300,
    'timeout_seconds' => 10,
    'confirm_failures' => 2,
    'reminder_seconds' => 3_600,
    'settings' => ['method' => 'GET'],
];

return [
    'a monitor is created, found and changed' => fn () => withMigratedDb(function (Db $db) use ($values): void {
        $monitors = new MonitorRepo($db);
        $id = $monitors->create(MonitorRepo::TYPE_HTTP, $values, 1_100, 1_000);
        $monitor = $monitors->find($id);
        assertSame(['Shop', 'http', 'pending', ['method' => 'GET'], 1_100, 1_000], [
            $monitor['name'], $monitor['type'], $monitor['state'], $monitor['settings'],
            $monitor['next_check_at'], $monitor['created_at'],
        ]);
        assertSame(null, $monitors->find(99));

        $monitors->update($id, [...$values, 'name' => 'New', 'interval_seconds' => 60], 1_000);
        assertSame(['New', 60, 1_060], [
            $monitors->find($id)['name'], $monitors->find($id)['interval_seconds'], $monitors->find($id)['next_check_at'],
        ]);
        assertSame(3_600, $monitors->find($id)['reminder_seconds']);
        $monitors->update($id, [...$values, 'interval_seconds' => 3600, 'reminder_seconds' => null], 1_000);
        assertSame(null, $monitors->find($id)['reminder_seconds']);
        assertSame(1_060, $monitors->find($id)['next_check_at']);
    }),

    'monitors are sorted by name' => fn () => withMigratedDb(function (Db $db) use ($values): void {
        $monitors = new MonitorRepo($db);
        foreach (['b', 'C', 'a'] as $name) {
            $monitors->create(MonitorRepo::TYPE_HTTP, [...$values, 'name' => $name], 0, 0);
        }
        assertSame(['a', 'b', 'C'], array_column($monitors->all(), 'name'));
    }),

    'only a paused monitor is resumed, and starts over' => fn () => withMigratedDb(function (Db $db) use ($values): void {
        $monitors = new MonitorRepo($db);
        $id = $monitors->create(MonitorRepo::TYPE_HTTP, $values, 1_100, 1_000);
        $monitors->resume($id, 1_001);
        assertSame(1_100, $monitors->find($id)['next_check_at']);
        $monitors->pause($id, 1_002);
        assertSame('paused', $monitors->find($id)['state']);
        $monitors->resume($id, 1_003);
        assertSame(['pending', 1_003], [$monitors->find($id)['state'], $monitors->find($id)['next_check_at']]);
    }),

    'results and incidents are deleted with the monitor' => fn () => withMigratedDb(function (Db $db) use ($values): void {
        $monitors = new MonitorRepo($db);
        $id = $monitors->create(MonitorRepo::TYPE_HTTP, $values, 0, 0);
        $other = $monitors->create(MonitorRepo::TYPE_HTTP, $values, 0, 0);
        foreach ([$id, $other] as $monitorId) {
            $db->insert('checks', ['monitor_id' => $monitorId, 'checked_at' => 1, 'is_ok' => 1]);
            $db->insert('incidents', ['monitor_id' => $monitorId, 'started_at' => 1, 'cause' => 'dns']);
        }
        $monitors->delete($id);
        assertSame([$other], array_column($monitors->all(), 'id'));
        assertSame([1, 1], [$db->value('SELECT COUNT(*) FROM checks'), $db->value('SELECT COUNT(*) FROM incidents')]);
    }),

    'credentials are stored encrypted' => fn () => withMigratedDb(function (Db $db) use ($values): void {
        $monitors = new MonitorRepo($db);
        $store = new CredentialStore(new Crypto(TEST_KEY));
        $credentials = new Credentials('login-name', 'pass-word', ['X-Key' => 'header-value']);
        $settings = $store->addTo(['method' => 'GET'], $credentials);
        $id = $monitors->create(MonitorRepo::TYPE_HTTP, [...$values, 'settings' => $settings], 0, 0);

        $raw = (string) $db->value('SELECT settings FROM monitors');
        foreach (['login-name', 'pass-word', 'X-Key', 'header-value'] as $secret) {
            assertTrue(!str_contains($raw, $secret), $secret);
        }
        assertTrue($store->read($monitors->find($id)) == $credentials);
        assertSame(null, (new CredentialStore(new Crypto(strrev(TEST_KEY))))->read($monitors->find($id)));
        assertSame(['method' => 'GET'], $store->addTo(['method' => 'GET'], new Credentials()));
        assertSame(true, $store->read(['settings' => []])->isEmpty());
    }),
];
