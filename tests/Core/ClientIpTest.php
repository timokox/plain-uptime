<?php

declare(strict_types=1);

use App\Core\ClientIp;

$find = static fn (string $remote, ?string $forwarded, array $trusted): string => ClientIp::find(
    ['REMOTE_ADDR' => $remote] + ($forwarded === null ? [] : ['HTTP_X_FORWARDED_FOR' => $forwarded]),
    $trusted,
);

return [
    'the forwarded header is ignored without a trusted proxy' => function () use ($find): void {
        assertSame('192.0.2.1', $find('192.0.2.1', '198.51.100.7', []));
        assertSame('192.0.2.1', $find('192.0.2.1', '198.51.100.7', ['192.0.2.2']));
        assertSame('', ClientIp::find([], []));
    },

    'behind a trusted proxy the last foreign address counts' => function () use ($find): void {
        assertSame('198.51.100.7', $find('10.0.0.1', '198.51.100.7', ['10.0.0.1']));
        assertSame('198.51.100.7', $find('10.0.0.1', '1.1.1.1, 198.51.100.7', ['10.0.0.1']));
        assertSame('198.51.100.7', $find('10.0.0.1', '1.1.1.1, 198.51.100.7, 10.0.0.2', ['10.0.0.0/8']));
        assertSame('2001:db8::7', $find('fd00::1', '2001:db8::7', ['fd00::/8']));
    },

    'a missing or malformed header leaves the proxy address' => function () use ($find): void {
        assertSame('10.0.0.1', $find('10.0.0.1', null, ['10.0.0.1']));
        assertSame('10.0.0.1', $find('10.0.0.1', '198.51.100.7, unknown', ['10.0.0.1']));
    },

    'networks are compared bit by bit, invalid ones never match' => function () use ($find): void {
        assertSame('1.1.1.1', $find('192.0.2.127', '1.1.1.1', ['192.0.2.0/25']));
        assertSame('192.0.2.128', $find('192.0.2.128', '1.1.1.1', ['192.0.2.0/25']));
        assertSame('1.1.1.1', $find('::ffff:192.0.2.1', '1.1.1.1', ['192.0.2.1']));
        foreach (['', 'proxy', '192.0.2.1/33', '192.0.2.1/', '192.0.2.1/x', '::/0'] as $network) {
            assertSame('192.0.2.1', $find('192.0.2.1', '1.1.1.1', [$network]), $network);
        }
    },

    'IPv6 addresses count per /64 network' => function (): void {
        assertSame('2001:db8:1:2::/64', ClientIp::network('2001:db8:1:2:3:4:5:6'));
        assertSame(ClientIp::network('2001:db8:1:2::1'), ClientIp::network('2001:DB8:1:2:ffff::'));
        assertSame('192.0.2.1', ClientIp::network('192.0.2.1'));
        assertSame('192.0.2.1', ClientIp::network('::ffff:192.0.2.1'));
        assertSame('', ClientIp::network(''));
    },
];
