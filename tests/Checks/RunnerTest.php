<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CredentialStore;
use App\Checks\CronJob;
use App\Checks\DnsType;
use App\Checks\Heartbeats;
use App\Checks\HostCache;
use App\Checks\HttpType;
use App\Checks\MonitorLifecycle;
use App\Checks\MonitorTypes;
use App\Checks\Runner;
use App\Checks\TcpType;
use App\Core\Crypto;
use App\Core\Db;
use App\Core\Lock;
use App\Core\LogFiles;
use App\Notify\Notifier;
use App\Repos\CronRunRepo;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Stats\Statistics;

const RUN_AT = 100_000;

/** Creates a monitor that is due at the given time. */
$add = static fn (MonitorRepo $monitors, string $url, int $timeout = 5, int $dueAt = RUN_AT): int => $monitors->create(
    MonitorRepo::TYPE_HTTP,
    [
        'name' => $url,
        'target' => $url,
        'interval_seconds' => 60,
        'timeout_seconds' => $timeout,
        'confirm_failures' => 2,
        'settings' => ['method' => 'GET', 'expected_statuses' => '200-399', 'is_following_redirects' => true],
    ],
    $dueAt,
    1,
);
$runner = static fn (Db $db, int $parallel = 10, ?AddressGuard $guard = null, bool $hasMulti = true): Runner => new Runner(
    new MonitorRepo($db),
    new MonitorLifecycle($db, new MonitorRepo($db), new IncidentRepo($db), testMaintenance($db)),
    MonitorTypes::create($guard ?? new AddressGuard(true), new CredentialStore(new Crypto(TEST_KEY)), 'Test'),
    new HostCache($guard ?? new AddressGuard(true)),
    $parallel,
    static fn (): int => RUN_AT,
    $hasMulti,
);

return [
    'due monitors are checked and planned from the start of the run' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $ok = $add($monitors, testTarget('/status/200'));
        $redirected = $add($monitors, testTarget('/redirect/302?to=/status/404'));
        $early = $add($monitors, testTarget('/status/200'), dueAt: RUN_AT + 15);
        $later = $add($monitors, testTarget('/status/200'), dueAt: RUN_AT + 16);
        $paused = $add($monitors, testTarget('/status/200'));
        $monitors->pause($paused, 1);

        $summary = $runner($db)->run(20);
        assertSame([3, 0], [$summary->checked, $summary->remaining]);
        assertSame(['up', 'pending', 'up', 'pending'], array_map(fn (int $id): string => $monitors->find($id)['state'], [$ok, $redirected, $early, $later]));
        assertSame(['status', 404], [$monitors->latestResults($redirected, 1)[0]['error'], $monitors->latestResults($redirected, 1)[0]['status_code']]);
        assertSame([RUN_AT + 60, RUN_AT], [$monitors->find($ok)['next_check_at'], $monitors->find($ok)['last_checked_at']]);
        assertSame(RUN_AT + 16, $monitors->find($later)['next_check_at']);
        assertSame([$later], array_column($monitors->due(RUN_AT + 59, 10), 'id'));
    }),

    'without curl_multi the checks run one after the other' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $ok = $add($monitors, testTarget('/redirect/302?to=/status/200'));
        $failed = $add($monitors, testTarget('/status/500'));
        $summary = $runner($db, hasMulti: false)->run(20);
        assertSame([2, 0], [$summary->checked, $summary->remaining]);
        assertSame(['up', 'pending'], array_map(fn (int $id): string => $monitors->find($id)['state'], [$ok, $failed]));
        assertSame(500, $monitors->latestResults($failed, 1)[0]['status_code']);
    }),

    'checks run at the same time' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        foreach (range(1, 3) as $number) {
            $add($monitors, testTarget('/slow/600'));
        }
        $start = microtime(true);
        assertSame(3, $runner($db)->run(20)->checked);
        assertTrue(microtime(true) - $start < 1.5);
        assertSame(['up', 'up', 'up'], array_column($monitors->all(), 'state'));
    }),

    'the budget holds, and what does not fit stays due' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        foreach (range(1, 6) as $number) {
            $add($monitors, testTarget('/slow/3000'), timeout: 1, dueAt: RUN_AT - 10 + $number);
        }
        $start = microtime(true);
        $summary = $runner($db, parallel: 2)->run(5);
        assertTrue(microtime(true) - $start < 5);
        assertTrue($summary->checked >= 2 && $summary->remaining >= 1);
        assertSame(6, $summary->checked + $summary->remaining);
        assertSame($summary->checked + 1, $monitors->due(RUN_AT, 10)[0]['id']);
    }),

    'a timeout longer than the budget does not block a monitor for ever' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $add($monitors, testTarget('/slow/9000'), timeout: 20);
        $start = microtime(true);
        assertSame(1, $runner($db)->run(3)->checked);
        assertTrue(microtime(true) - $start < 3);
        assertSame('timeout', $monitors->latestResults(1, 1)[0]['error']);
    }),

    'a damaged monitor does not stop the others' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $broken = $add($monitors, 'http://127.0.0.1/', dueAt: 1);
        $unreadable = $add($monitors, 'http://127.0.0.1/', dueAt: 2);
        $blocked = $add($monitors, 'http://127.0.0.1/', dueAt: 3);
        $db->run("UPDATE monitors SET settings = '{}' WHERE id = :id", ['id' => $broken]);
        $db->run("UPDATE monitors SET settings = '{\"credentials\":\"x\"}' WHERE id = :id", ['id' => $unreadable]);
        $log = ini_set('error_log', '/dev/null');
        assertSame(3, $runner($db, guard: new AddressGuard(false))->run(10)->checked);
        ini_set('error_log', $log);
        assertSame(['internal', 'credentials_unreadable', 'blocked_address'], array_map(
            fn (int $id): string => $monitors->latestResults($id, 1)[0]['error'],
            [$broken, $unreadable, $blocked],
        ));
    }),

    'every host is looked up once per run, and once more for all retries together' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $add($monitors, 'http://a.invalid/1');
        $add($monitors, 'http://a.invalid/2');
        $add($monitors, 'http://b.invalid/');
        $asked = [];
        $guard = new AddressGuard(false, function (string $host) use (&$asked): array {
            $asked[] = $host;
            return [];
        });
        $runner($db, guard: $guard)->run(20);
        assertSame(['a.invalid', 'b.invalid', 'a.invalid', 'b.invalid'], $asked);
        assertSame('dns', $monitors->latestResults(2, 1)[0]['error']);
    }),

    'a short disturbance disappears with the retry' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $name = bin2hex(random_bytes(4));
        $id = $add($monitors, testTarget("/flaky/{$name}"), timeout: 1);
        assertSame(1, $runner($db)->run(10)->checked);
        assertSame(['up', 0], [$monitors->find($id)['state'], $monitors->find($id)['consecutive_failures']]);
        assertSame([1], array_column($monitors->latestResults($id, 5), 'is_ok'));
    }),

    'a failed retry does not count as a second failure' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $id = $add($monitors, testTarget('/status/500'), timeout: 1);
        $start = microtime(true);
        $runner($db)->run(10);
        assertTrue(microtime(true) - $start >= 3, 'no retry');
        assertSame(['pending', 1], [$monitors->find($id)['state'], $monitors->find($id)['consecutive_failures']]);
        assertSame(1, count($monitors->latestResults($id, 5)));
    }),

    'types that run one by one get their share next to slow servers' => fn () => withMigratedDb(function (Db $db) use ($add): void {
        $monitors = new MonitorRepo($db);
        foreach (range(1, 8) as $number) {
            $add($monitors, testTarget('/slow/9000'), timeout: 2);
        }
        $values = ['name' => 'x', 'interval_seconds' => 60, 'timeout_seconds' => 2, 'confirm_failures' => 1];
        $dns = $monitors->create('dns', [...$values, 'target' => 'example.org', 'settings' => ['record_type' => 'A', 'expected' => []]], RUN_AT, 1);
        $failing = $monitors->create('dns', [...$values, 'target' => 'gone.example.org', 'settings' => ['record_type' => 'A', 'expected' => []]], RUN_AT, 1);
        $port = $monitors->create('tcp', [...$values, 'target' => '127.0.0.1:8199', 'settings' => []], 1, 1);
        $guard = new AddressGuard(true);
        $types = new MonitorTypes([
            'http' => new HttpType($guard, new CredentialStore(new Crypto(TEST_KEY)), 'Test'),
            'tcp' => new TcpType($guard),
            'dns' => new DnsType(static fn (string $host): array => $host === 'example.org' ? [['type' => 'A', 'ip' => '192.0.2.1']] : []),
        ]);
        $lifecycle = new MonitorLifecycle($db, $monitors, $incidents = new IncidentRepo($db), testMaintenance($db));
        $start = microtime(true);
        $summary = (new Runner($monitors, $lifecycle, $types, new HostCache($guard), 1, static fn (): int => RUN_AT))->run(7);
        assertTrue(microtime(true) - $start < 7 && $summary->remaining > 0);
        assertSame(['up', 'down', 'up'], array_map(fn (int $id): string => $monitors->find($id)['state'], [$dns, $failing, $port]));
        assertSame('dns_missing', $incidents->ofMonitor($failing, RUN_AT, 1)[0]['cause']);
    }),

    'a monitor of an unknown type fails without stopping the others' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $unknown = $add($monitors, 'http://127.0.0.1/');
        $db->run("UPDATE monitors SET type = 'other'");
        $ok = $add($monitors, testTarget('/status/200'));
        $log = ini_set('error_log', '/dev/null');
        assertSame(2, $runner($db)->run(10)->checked);
        ini_set('error_log', $log);
        assertSame(['internal', null], [$monitors->latestResults($unknown, 1)[0]['error'], $monitors->latestResults($ok, 1)[0]['error']]);
    }),

    'one run handles all kinds of monitors and reports what is missing' => fn () => withMigratedDb(
        fn (Db $db) => withTempDir(function (string $directory) use ($db, $runner, $add): void {
            [$monitors, $incidents] = [new MonitorRepo($db), new IncidentRepo($db)];
            $values = ['interval_seconds' => 60, 'timeout_seconds' => 2, 'confirm_failures' => 1];
            $http = $add($monitors, testTarget('/status/200'));
            $tls = $monitors->create('tls', [...$values, 'name' => 'TLS', 'target' => '127.0.0.1:1', 'settings' => ['warn_days' => 14]], RUN_AT, 1);
            $settings = ['grace_seconds' => 60];
            [$late, $punctual, $new] = array_map(
                static fn (string $name): int => $monitors->create('heartbeat', [...$values, 'name' => $name, 'target' => '', 'settings' => $settings], 1, 1, $name),
                ['late', 'punctual', 'new'],
            );
            $notifier = new Notifier($monitors, $incidents, new OutboxRepo($db), testMaintenance($db));
            $lifecycle = new MonitorLifecycle($db, $monitors, $incidents, testMaintenance($db), $notifier->notify(...));
            $lifecycle->recordPing($late, RUN_AT - 121);
            $lifecycle->recordPing($punctual, RUN_AT - 120);
            addTestChannel($db, [$http, $tls, $late, $punctual, $new]);
            $channel = new RecordingChannel();
            $job = new CronJob(
                new Lock($directory, 'cron'),
                new CronRunRepo($db),
                $runner($db),
                new Heartbeats($monitors, $lifecycle),
                $notifier,
                testDispatcher($db, $channel),
                testResetMailer($db),
                new Statistics($db, new StatsRepo($db), new SettingsRepo($db)),
                new LogFiles($directory),
                static fn (): int => RUN_AT,
            );
            assertSame(2, $job->run('cli', 10)->checked);
            assertSame(['up', 'down', 'down', 'up', 'pending'], array_map(
                static fn (int $id): string => $monitors->find($id)['state'],
                [$http, $tls, $late, $punctual, $new],
            ));
            assertSame(['Down: late'], array_column($channel->sent, 'subject'));
            assertTrue(str_contains($channel->sent[0]->text, 'Address: Heartbeat'), $channel->sent[0]->text);
        }),
    ),

    'a run is recorded, and a second one at the same time refused' => fn () => withMigratedDb(
        fn (Db $db) => withTempDir(function (string $directory) use ($db, $runner): void {
            $runs = new CronRunRepo($db);
            $job = new CronJob(new Lock($directory, 'cron'), $runs, $runner($db), new Heartbeats(new MonitorRepo($db), new MonitorLifecycle($db, new MonitorRepo($db), new IncidentRepo($db), testMaintenance($db))), new Notifier(new MonitorRepo($db), new IncidentRepo($db), new OutboxRepo($db), testMaintenance($db)), testDispatcher($db, new RecordingChannel()), testResetMailer($db), new Statistics($db, new StatsRepo($db), new SettingsRepo($db)), new LogFiles($directory), fn (): int => RUN_AT);
            $other = new Lock($directory, 'cron');
            $other->acquire();
            assertSame(null, $job->run('cli', 5));
            assertSame([], $runs->latest(5));
            $other->release();
            assertSame(0, $job->run('cli', 5)->checked);
            $run = $runs->latest(5)[0];
            assertSame([RUN_AT, 'cli', 0, 0], [$run['started_at'], $run['source'], $run['checked'], $run['remaining']]);
        }),
    ),
];
