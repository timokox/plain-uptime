<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CheckResult;
use App\Checks\Credentials;
use App\Checks\MonitorForm;
use App\Checks\TcpType;
use App\Checks\TlsType;

$type = static fn (bool $isPrivateAllowed = true): TlsType => new TlsType(new TcpType(new AddressGuard($isPrivateAllowed)));

/** Writes ca.pem and server.pem, a certificate for "tls.test" that is signed by it and valid for $days. */
$issue = static function (string $directory, int $days): void {
    file_put_contents("{$directory}/openssl.cnf", "[req]\ndistinguished_name=dn\n[dn]\n[ca]\nbasicConstraints=critical,CA:TRUE\n"
        . "subjectKeyIdentifier=hash\nkeyUsage=critical,keyCertSign\n[server]\nsubjectAltName=DNS:tls.test\n");
    $options = [
        'config' => "{$directory}/openssl.cnf", 'digest_alg' => 'sha256',
        'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1',
    ];
    $sign = static function (string $name, string $section, ?array $issuer, int $days) use ($options): array {
        $key = openssl_pkey_new($options);
        $request = openssl_csr_new(['commonName' => $name], $key, $options);
        $certificate = openssl_csr_sign(
            $request,
            $issuer[0] ?? null,
            $issuer[1] ?? $key,
            $days,
            [...$options, 'x509_extensions' => $section],
            random_int(1, PHP_INT_MAX),
        );
        return [$certificate, $key];
    };
    $authority = $sign('Test CA', 'ca', null, 10);
    [$certificate, $key] = $sign('tls.test', 'server', $authority, $days);
    openssl_x509_export_to_file($authority[0], "{$directory}/ca.pem");
    openssl_x509_export($certificate, $text);
    openssl_pkey_export($key, $keyText, null, $options);
    file_put_contents("{$directory}/server.pem", $text . $keyText);
};

/**
 * Checks a server that runs in the same process: both sides take turns until the check is over.
 *
 * @return array{CheckResult, string} result and what the server received after the handshake
 */
$check = static function (string $name = 'tls.test', int $days = 30, bool $isTrusted = true) use ($type, $issue): array {
    $outcome = null;
    withTempDir(function (string $directory) use ($name, $days, $isTrusted, $type, $issue, &$outcome): void {
        $issue($directory, $days);
        if ($days === 0) {
            // It ends in the second in which it was issued.
            usleep(1_100_000);
        }
        $server = stream_socket_server('tcp://127.0.0.1:0', context: stream_context_create(['ssl' => ['local_cert' => "{$directory}/server.pem"]]));
        $port = (int) substr((string) strrchr(stream_socket_get_name($server, false), ':'), 1);
        // The name does not exist, so only the checked address can answer.
        $check = $type()->create(['target' => "{$name}:{$port}", 'timeout_seconds' => 5], static fn (): array => ['127.0.0.1'], 5);
        $handle = $check->next();
        if ($isTrusted) {
            curl_setopt($handle, CURLOPT_CAINFO, "{$directory}/ca.pem");
        }
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $handle);
        [$connection, $isEncrypted, $received] = [null, false, ''];
        do {
            curl_multi_exec($multi, $running);
            $connection ??= @stream_socket_accept($server, 0) ?: null;
            if ($connection !== null && $isEncrypted === false) {
                stream_set_blocking($connection, false);
                // 0 means that the handshake needs more data. Failures are the client's to report.
                $isEncrypted = match (@stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
                    true => true,
                    0 => false,
                    default => null,
                };
            }
            $message = curl_multi_info_read($multi);
            usleep(1_000);
        } while ($message === false);
        $check->finish($message['result']);
        curl_multi_remove_handle($multi, $handle);
        if ($isEncrypted === true) {
            $received = (string) @fread($connection, 100);
        }
        assertSame(null, $check->next());
        $outcome = [$check->result(), $received];
    });
    return $outcome;
};
$post = [
    'host' => 'Example.org', 'port' => '443', 'warn_days' => '14', 'interval' => '300', 'timeout' => '10',
    'confirm_failures' => '2', 'reminder' => '0',
];

return [
    'a valid certificate is a success with its end, and nothing is sent' => function () use ($check): void {
        [$result, $received] = $check();
        assertSame([true, null, null, ''], [$result->isOk, $result->error, $result->detail, $received]);
        assertTrue(abs((int) $result->expiresAt - time() - 30 * 86_400) < 120, "end: {$result->expiresAt}");
        assertTrue($result->tlsMs !== null && $result->responseMs >= $result->connectMs);
    },

    'an expired, unknown or foreign certificate is a failure' => function () use ($check): void {
        foreach (['expired' => ['days' => 0], 'unknown' => ['isTrusted' => false], 'foreign' => ['name' => 'other.test']] as $case => $changes) {
            [$result] = $check(...$changes);
            assertSame([false, 'tls_certificate', null], [$result->isOk, $result->error, $result->expiresAt], $case);
            assertTrue((string) $result->detail !== '', $case);
        }
    },

    'closed ports and internal addresses have their own errors' => function () use ($type): void {
        $run = static fn (string $target, bool $isPrivateAllowed): CheckResult => $type($isPrivateAllowed)
            ->create(['target' => $target, 'timeout_seconds' => 2], (new AddressGuard($isPrivateAllowed))->addresses(...), 5)
            ->run();
        assertSame('connect', $run('127.0.0.1:1', true)->error);
        assertSame('blocked_address', $run('127.0.0.1:443', false)->error);
    },

    'a service without encryption is a failure' => function () use ($type): void {
        $port = parse_url(testTarget('/'), PHP_URL_PORT);
        $result = $type()->create(['target' => "127.0.0.1:{$port}", 'timeout_seconds' => 2], static fn (): array => [], 5)->run();
        assertSame([false, true], [$result->isOk, in_array($result->error, ['tls', 'no_answer', 'timeout'], true)], (string) $result->error);
    },

    'the form takes host, port and days, and gives them back' => function () use ($type, $post): void {
        $form = new MonitorForm($type(false));
        $result = $form->validate($post);
        assertSame(
            [[], 'example.org:443', 'example.org', ['warn_days' => 14]],
            [$result['errors'], $result['values']['target'], $result['values']['name'], $result['values']['settings']],
        );
        assertSame('example.org:993', $form->validate([...$post, 'port' => '993'])['values']['name']);
        $input = $form->fromMonitor($result['values'], new Credentials());
        assertSame(['example.org', '443', '14'], [$input['host'], $input['port'], $input['warn_days']]);
        foreach ([['warn_days', ''], ['warn_days', '0'], ['warn_days', '91'], ['warn_days', '1.5'], ['host', '10.0.0.1'], ['port', '0']] as [$field, $value]) {
            assertSame([$field], array_keys($form->validate([...$post, $field => $value])['errors']), "{$field} {$value}");
        }
    },
];
