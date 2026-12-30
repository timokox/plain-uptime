<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CheckFailure;

$guard = static fn (array $addresses): AddressGuard => new AddressGuard(false, static fn (): array => $addresses);

return [
    'internal and reserved addresses are not public' => function (): void {
        foreach ([
            '0.0.0.0', '10.1.2.3', '100.64.0.1', '100.127.255.255', '127.0.0.1', '127.255.255.254',
            '169.254.169.254', '172.16.0.1', '172.31.255.255', '192.0.0.1', '192.0.2.1', '192.168.1.1',
            '198.19.0.1', '224.0.0.1', '240.0.0.1', '255.255.255.255',
            '::', '::1', '::127.0.0.1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', 'fc00::1', 'fd12::1', 'fe80::1', 'fec0::1',
            'ff02::1', '2001::1', '2001:db8::1', '2002:7f00:1::', '64:ff9b::7f00:1', '64:ff9b:1::1',
            'localhost', '127.1', '',
        ] as $address) {
            assertSame(false, AddressGuard::isPublic($address), $address);
        }
    },

    'neighbours of blocked networks and ordinary addresses are public' => function (): void {
        foreach ([
            '1.1.1.1', '9.255.255.255', '11.0.0.0', '100.63.255.255', '100.128.0.0', '172.15.255.255',
            '172.32.0.0', '192.167.255.255', '223.255.255.255', '::ffff:1.1.1.1', '2606:4700::1111',
            '2001:4860:4860::8888', '64:ff9b::101:101',
        ] as $address) {
            assertSame(true, AddressGuard::isPublic($address), $address);
        }
    },

    'public addresses are returned for the connection' => function () use ($guard): void {
        assertSame(['1.1.1.1', '2606:4700::1111'], $guard(['1.1.1.1', '2606:4700::1111'])->addresses('example.org'));
        assertSame(['1.1.1.1'], $guard([])->addresses('1.1.1.1'));
    },

    'one internal address blocks the host' => function () use ($guard): void {
        foreach ([['127.0.0.1'], ['1.1.1.1', '10.0.0.1'], ['1.1.1.1', '::1']] as $addresses) {
            $failure = assertThrows(CheckFailure::class, fn () => $guard($addresses)->addresses('example.org'));
            assertSame('blocked_address', $failure->error);
        }
        $failure = assertThrows(CheckFailure::class, fn () => $guard([])->addresses('::1'));
        assertSame('blocked_address', $failure->error);
    },

    'an unknown host is a DNS error' => function () use ($guard): void {
        assertSame('dns', assertThrows(CheckFailure::class, fn () => $guard([])->addresses('nope.invalid'))->error);
    },

    'the setting switches the protection off' => function (): void {
        assertSame([], (new AddressGuard(true, static fn (): array => ['127.0.0.1']))->addresses('localhost'));
    },
];
