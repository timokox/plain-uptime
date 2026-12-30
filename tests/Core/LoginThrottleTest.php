<?php

declare(strict_types=1);

use App\Core\Db;
use App\Core\LoginThrottle;
use App\Core\Signer;
use App\Repos\LoginAttemptRepo;

$withThrottle = static fn (callable $test) => withMigratedDb(
    fn (Db $db) => $test(new LoginThrottle(new LoginAttemptRepo($db), new Signer(TEST_KEY)), $db),
);
/** Attempts until the lock, at most 200. */
$countAllowed = static function (LoginThrottle $throttle, array $limits, int $now): int {
    $count = 0;
    while ($count < 200 && $throttle->reserve($limits, $now) === null) {
        $count++;
    }
    return $count;
};

return [
    'one name from one address gets five attempts, whatever its case' => fn () => $withThrottle(
        function (LoginThrottle $throttle) use ($countAllowed): void {
            assertSame(5, $countAllowed($throttle, $throttle->loginLimits('admin', '192.0.2.1', null, false), 1_000));
            assertSame(1_900, $throttle->reserve($throttle->loginLimits('ADMIN', '192.0.2.1', null, false), 1_100));
        },
    ),

    'other names and addresses are not affected' => fn () => $withThrottle(
        function (LoginThrottle $throttle) use ($countAllowed): void {
            $countAllowed($throttle, $throttle->loginLimits('admin', '192.0.2.1', null, false), 1_000);
            assertSame(null, $throttle->reserve($throttle->loginLimits('other', '192.0.2.1', null, false), 1_000));
            assertSame(null, $throttle->reserve($throttle->loginLimits('admin', '192.0.2.2', null, false), 1_000));
        },
    ),

    'one address gets twenty attempts over all names' => fn () => $withThrottle(function (LoginThrottle $throttle): void {
        foreach (range(1, 20) as $number) {
            assertSame(null, $throttle->reserve($throttle->loginLimits("name$number", '192.0.2.1', null, false), 1_000));
        }
        assertSame(1_900, $throttle->reserve($throttle->loginLimits('fresh', '192.0.2.1', null, false), 1_000));
    }),

    'refused attempts do not extend the lock' => fn () => $withThrottle(
        function (LoginThrottle $throttle) use ($countAllowed): void {
            $limits = $throttle->loginLimits('admin', '192.0.2.1', null, false);
            $countAllowed($throttle, $limits, 1_000);
            assertSame(1_900, $throttle->reserve($limits, 1_899));
            assertSame(null, $throttle->reserve($limits, 1_900));
        },
    ),

    'known browsers and solved captchas pass a lock caused by others, with limits of their own' => fn () => $withThrottle(
        function (LoginThrottle $throttle) use ($countAllowed): void {
            $countAllowed($throttle, $throttle->loginLimits('admin', '192.0.2.1', null, false), 1_000);
            assertSame(10, $countAllowed($throttle, $throttle->loginLimits('admin', '192.0.2.1', 'device', false), 1_000));
            assertSame(100, $countAllowed($throttle, $throttle->loginLimits('admin', '192.0.2.1', 'device', true), 1_000));
            assertSame(null, $throttle->reserve($throttle->loginLimits('admin', '192.0.2.1', 'other', false), 1_000));
        },
    ),

    'success clears the name but not the whole address' => fn () => $withThrottle(
        function (LoginThrottle $throttle, Db $db): void {
            $throttle->reserve($throttle->loginLimits('other', '192.0.2.1', null, false), 1_000);
            $limits = $throttle->loginLimits('admin', '192.0.2.1', null, false);
            $throttle->reserve($limits, 1_000);
            $throttle->reserve($limits, 1_001);
            $throttle->clear($limits);
            $count = static fn (string $kind): int =>
                $db->value('SELECT COUNT(*) FROM login_attempts WHERE bucket LIKE :kind', ['kind' => "$kind:%"]);
            assertSame(1, $count('name'));
            assertSame(2, $count('network'));
        },
    ),

    'a value can be used once' => fn () => $withThrottle(function (LoginThrottle $throttle): void {
        assertSame(true, $throttle->useOnce('a', 1_000));
        assertSame(false, $throttle->useOnce('a', 1_001));
        assertSame(true, $throttle->useOnce('b', 1_001));
    }),

    'neither names nor addresses are stored, and old rows disappear' => fn () => $withThrottle(
        function (LoginThrottle $throttle, Db $db): void {
            $throttle->reserve($throttle->loginLimits('admin', '192.0.2.1', null, false), 1_000);
            $dump = json_encode($db->all('SELECT * FROM login_attempts'));
            assertTrue(!str_contains($dump, 'admin') && !str_contains($dump, '192.0.2'));
            $throttle->reserve($throttle->loginLimits('x', '192.0.2.9', null, false), 5_000);
            assertSame(2, $db->value('SELECT COUNT(*) FROM login_attempts'));
        },
    ),

    'a missing key is refused' => function (): void {
        assertThrows(RuntimeException::class, fn () => new Signer(''));
    },
];
