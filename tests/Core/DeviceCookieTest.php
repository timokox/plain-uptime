<?php

declare(strict_types=1);

use App\Core\DeviceCookie;
use App\Core\Signer;

$user = ['id' => 1, 'password_hash' => 'hash'];
$device = new DeviceCookie(new Signer(TEST_KEY), '', true);

return [
    'recognises its own cookie, each with a different ID' => function () use ($user, $device): void {
        $cookie = $device->create($user, 1_000);
        assertSame(32, strlen($device->id($cookie, $user, 1_000)));
        assertSame($device->id($cookie, $user, 1_000), $device->id($cookie, $user, 2_000));
        assertTrue($device->id($cookie, $user, 1_000) !== $device->id($device->create($user, 1_000), $user, 1_000));
    },

    'refuses other users, old passwords, expired and changed cookies' => function () use ($user, $device): void {
        $cookie = $device->create($user, 1_000);
        assertSame(null, $device->id($cookie, null, 1_000));
        assertSame(null, $device->id($cookie, ['id' => 2] + $user, 1_000));
        assertSame(null, $device->id($cookie, ['password_hash' => 'new'] + $user, 1_000));
        assertSame(null, $device->id($cookie, $user, 1_000 + 180 * 86400));
        foreach ([null, '', [$cookie], 'x' . $cookie, $cookie . "\n", str_replace('.', '.9', $cookie)] as $wrong) {
            assertSame(null, $device->id($wrong, $user, 1_000));
        }
    },
];
