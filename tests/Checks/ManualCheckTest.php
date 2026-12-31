<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CredentialStore;
use App\Checks\ManualCheck;
use App\Checks\MonitorTypes;
use App\Core\Crypto;
use App\Core\Lock;
use App\Core\Session;

$monitor = [
    'id' => 7,
    'type' => 'http',
    'target' => 'http://127.0.0.1/',
    'timeout_seconds' => 1,
    'settings' => ['method' => 'GET', 'expected_statuses' => '200-399', 'is_following_redirects' => true],
];
$with = static fn (callable $test) => withSession(static fn (Session $session) => withTempDir(
    static function (string $directory) use ($session, $test): void {
        $guard = new AddressGuard(false);
        $types = MonitorTypes::create($guard, new CredentialStore(new Crypto(TEST_KEY)), 'Test');
        $lock = new Lock($directory, 'manual-check');
        $test(new ManualCheck($session, $lock, $types, $guard, 5), $directory);
    },
));

return [
    'the result is shown once, and only for its monitor' => fn () => $with(function (ManualCheck $check) use ($monitor): void {
        assertSame(null, $check->takeResult(7));
        $check->run($monitor);
        $result = $check->takeResult(7);
        assertSame([false, 'blocked_address'], [$result->isOk, $result->error]);
        assertSame(null, $check->takeResult(7));

        $check->run($monitor);
        assertSame(null, $check->takeResult(8));
    }),

    'a second check at the same time is refused' => fn () => $with(function (ManualCheck $check, string $directory) use ($monitor): void {
        $other = new Lock($directory, 'manual-check');
        $other->acquire();
        $check->run($monitor);
        assertSame('busy', $check->takeResult(7)->error);
        $other->release();
        $check->run($monitor);
        assertSame('blocked_address', $check->takeResult(7)->error);
    }),

    'unreadable credentials are reported instead of being left out' => fn () => $with(function (ManualCheck $check) use ($monitor): void {
        $monitor['settings']['credentials'] = 'damaged';
        $check->run($monitor);
        assertSame('credentials_unreadable', $check->takeResult(7)->error);
    }),
];
