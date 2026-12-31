<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CheckResult;
use App\Checks\Credentials;
use App\Checks\MonitorForm;
use App\Checks\TcpType;

$check = static fn (string $target, ?AddressGuard $guard = null): CheckResult => (new TcpType(new AddressGuard(true)))
    ->create(['target' => $target, 'timeout_seconds' => 2], ($guard ?? new AddressGuard(true))->addresses(...), 5)
    ->run();
/** Calls $test with the port of a server that only accepts connections. */
$withServer = static function (string $address, callable $test): void {
    $server = stream_socket_server("tcp://{$address}:0");
    try {
        $test((int) substr((string) strrchr(stream_socket_get_name($server, false), ':'), 1), $server);
    } finally {
        fclose($server);
    }
};
$post = ['host' => 'Mail.Example.org', 'port' => '25', 'interval' => '300', 'timeout' => '10', 'confirm_failures' => '2', 'reminder' => '0'];

return [
    'an open port is a success, and nothing is sent' => fn () => $withServer('127.0.0.1', function (int $port, $server) use ($check): void {
        $result = $check("127.0.0.1:{$port}");
        assertSame([true, null, null], [$result->isOk, $result->error, $result->statusCode]);
        assertTrue($result->responseMs !== null);
        assertSame('', stream_get_contents(stream_socket_accept($server, 1)));
    }),

    'IPv6 works as well' => fn () => $withServer('[::1]', function (int $port) use ($check): void {
        assertSame(true, $check("[::1]:{$port}")->isOk);
    }),

    'a closed port and an unknown host have their own errors' => function () use ($check): void {
        assertSame([false, 'connect', null], [$check('127.0.0.1:1')->isOk, $check('127.0.0.1:1')->error, $check('127.0.0.1:1')->responseMs]);
        assertSame('dns', $check('nope.invalid:25', new AddressGuard(false, static fn (): array => []))->error);
    },

    'internal addresses are blocked before the connection' => function () use ($check): void {
        assertSame('blocked_address', $check('127.0.0.1:25', new AddressGuard(false))->error);
        assertSame('blocked_address', $check('rebind.invalid:25', new AddressGuard(false, static fn (): array => ['10.0.0.1']))->error);
    },

    'the connection goes to the checked address' => fn () => $withServer('127.0.0.1', function (int $port): void {
        // The name does not exist, so only the pinned address can answer.
        $check = (new TcpType(new AddressGuard(true)))->create(
            ['target' => "pinned.invalid:{$port}", 'timeout_seconds' => 2],
            static fn (): array => ['127.0.0.1'],
            5,
        );
        assertSame(true, $check->run()->isOk);
    }),

    'host and port become the target and come back' => function () use ($post): void {
        $form = new MonitorForm(new TcpType(new AddressGuard(false)));
        $result = $form->validate($post);
        assertSame([[], 'mail.example.org:25', 'mail.example.org:25', []], [$result['errors'], $result['values']['target'], $result['values']['name'], $result['values']['settings']]);
        foreach (['2606:4700::1111', '[2606:4700::1111]'] as $host) {
            $values = $form->validate([...$post, 'host' => $host])['values'];
            assertSame('[2606:4700::1111]:25', $values['target']);
            assertSame(['2606:4700::1111', '25'], array_slice(array_values($form->fromMonitor($values, new Credentials())), -2));
        }
    },

    'wrong hosts and ports are refused' => function () use ($post): void {
        $form = new MonitorForm(new TcpType(new AddressGuard(false)));
        foreach ([
            ['host', ''], ['host', 'https://example.org'], ['host', 'example.org:25'], ['host', 'example.org/x'], ['host', 'user@example.org'],
            ['host', '127.0.0.1'], ['host', '::1'], ['host', '2130706433'], ['host', "a\nb"],
            ['port', ''], ['port', '0'], ['port', '65536'], ['port', '025'], ['port', '2.5'],
        ] as [$field, $value]) {
            assertSame([$field], array_keys($form->validate([...$post, $field => $value])['errors']), "{$field} {$value}");
        }
    },
];
