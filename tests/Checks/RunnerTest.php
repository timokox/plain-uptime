<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CheckResult;
use App\Checks\CredentialStore;
use App\Checks\CronJob;
use App\Checks\HostCache;
use App\Checks\HttpCheckFactory;
use App\Checks\Runner;
use App\Core\Crypto;
use App\Core\Db;
use App\Core\Lock;
use App\Repos\CronRunRepo;
use App\Repos\MonitorRepo;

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
$runner = static fn (MonitorRepo $monitors, int $parallel = 10, ?AddressGuard $guard = null): Runner => new Runner(
    $monitors,
    new HttpCheckFactory(new CredentialStore(new Crypto(TEST_KEY)), 'Test'),
    new HostCache($guard ?? new AddressGuard(true)),
    $parallel,
    static fn (): int => RUN_AT,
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

        $summary = $runner($monitors)->run(20);
        assertSame([3, 0], [$summary->checked, $summary->remaining]);
        assertSame([$ok => true, $redirected => false, $early => true], $monitors->latestOutcomes());
        assertSame(['status', 404], [$monitors->latestResults($redirected, 1)[0]['error'], $monitors->latestResults($redirected, 1)[0]['status_code']]);
        assertSame([RUN_AT + 60, RUN_AT], [$monitors->find($ok)['next_check_at'], $monitors->find($ok)['last_checked_at']]);
        assertSame(RUN_AT + 16, $monitors->find($later)['next_check_at']);
        assertSame([$later], array_column($monitors->due(RUN_AT + 59, 10), 'id'));
    }),

    'checks run at the same time' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        foreach (range(1, 3) as $number) {
            $add($monitors, testTarget('/slow/600'));
        }
        $start = microtime(true);
        assertSame(3, $runner($monitors)->run(20)->checked);
        assertTrue(microtime(true) - $start < 1.5);
        assertSame([true, true, true], array_values($monitors->latestOutcomes()));
    }),

    'the budget holds, and what does not fit stays due' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        foreach (range(1, 6) as $number) {
            $add($monitors, testTarget('/slow/3000'), timeout: 1, dueAt: RUN_AT - 10 + $number);
        }
        $start = microtime(true);
        $summary = $runner($monitors, parallel: 2)->run(5);
        assertTrue(microtime(true) - $start < 5);
        assertTrue($summary->checked >= 2 && $summary->remaining >= 1);
        assertSame(6, $summary->checked + $summary->remaining);
        assertSame($summary->checked + 1, $monitors->due(RUN_AT, 10)[0]['id']);
    }),

    'a timeout longer than the budget does not block a monitor for ever' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $add($monitors, testTarget('/slow/9000'), timeout: 20);
        $start = microtime(true);
        assertSame(1, $runner($monitors)->run(3)->checked);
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
        assertSame(3, $runner($monitors, guard: new AddressGuard(false))->run(10)->checked);
        ini_set('error_log', $log);
        assertSame(['internal', 'credentials_unreadable', 'blocked_address'], array_map(
            fn (int $id): string => $monitors->latestResults($id, 1)[0]['error'],
            [$broken, $unreadable, $blocked],
        ));
    }),

    'every host is looked up once per run' => fn () => withMigratedDb(function (Db $db) use ($add, $runner): void {
        $monitors = new MonitorRepo($db);
        $add($monitors, 'http://a.invalid/1');
        $add($monitors, 'http://a.invalid/2');
        $add($monitors, 'http://b.invalid/');
        $asked = [];
        $guard = new AddressGuard(false, function (string $host) use (&$asked): array {
            $asked[] = $host;
            return [];
        });
        $runner($monitors, guard: $guard)->run(10);
        assertSame(['a.invalid', 'b.invalid'], $asked);
        assertSame('dns', $monitors->latestResults(2, 1)[0]['error']);
    }),

    'the result of a monitor deleted or paused meanwhile is dropped' => fn () => withMigratedDb(function (Db $db) use ($add): void {
        $monitors = new MonitorRepo($db);
        $id = $add($monitors, 'http://a.invalid/');
        assertSame(false, $monitors->saveResult(99, new CheckResult(true), 1, 2));
        $monitors->pause($id, 1);
        assertSame(false, $monitors->saveResult($id, new CheckResult(true), 1, 2));
        assertSame(0, $db->value('SELECT COUNT(*) FROM checks'));
    }),

    'a run is recorded, and a second one at the same time refused' => fn () => withMigratedDb(
        fn (Db $db) => withTempDir(function (string $directory) use ($db, $runner): void {
            $runs = new CronRunRepo($db);
            $job = new CronJob(new Lock($directory, 'cron'), $runs, $runner(new MonitorRepo($db)), fn (): int => RUN_AT);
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
