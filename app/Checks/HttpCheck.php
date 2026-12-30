<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use CurlHandle;

/**
 * One check of an HTTP address. The caller runs the transfers, so that several checks can share
 * curl_multi: as long as next() returns a handle, execute it and pass the outcome to finish().
 *
 * Redirects are followed here instead of by curl, because every new address has to be checked first.
 */
final class HttpCheck
{
    private const int MAX_REDIRECTS = 5;
    private const array REDIRECT_CODES = [301, 302, 303, 307, 308];
    private const array CURL_ERRORS = [
        CURLE_COULDNT_RESOLVE_HOST => 'dns',
        CURLE_COULDNT_CONNECT => 'connect',
        CURLE_OPERATION_TIMEDOUT => 'timeout',
        CURLE_SSL_CONNECT_ERROR => 'tls',
        CURLE_SSL_PEER_CERTIFICATE => 'tls_certificate',
        CURLE_SSL_CACERT => 'tls_certificate',
        CURLE_GOT_NOTHING => 'no_answer',
        CURLE_RECV_ERROR => 'no_answer',
        CURLE_ABORTED_BY_CALLBACK => 'blocked_address',
    ];

    private TargetUrl $url;
    private string $method;
    private ?CurlHandle $handle = null;
    private ?CheckResult $result = null;
    private bool $isSendingCredentials = true;
    private int $redirects = 0;
    private float $deadline;

    // Answer to the current request.
    private int $statusCode = 0;
    private ?string $location = null;
    private bool $isAnswered = false;

    // Added up over all requests, apart from the last two, which belong to the first one.
    private float $seconds = 0.0;
    private ?int $connectMs = null;
    private ?int $tlsMs = null;

    /**
     * @param Closure(string): list<string> $addresses see AddressGuard::addresses()
     * @param int|null $maxSeconds shortens the timeout of the monitor. Both cover all redirects together.
     */
    public function __construct(
        private readonly HttpSettings $settings,
        private readonly Closure $addresses,
        private readonly string $userAgent,
        ?int $maxSeconds = null,
    ) {
        $this->url = $settings->url;
        $this->method = $settings->method;
        $this->deadline = self::now() + min($settings->timeoutSeconds, $maxSeconds ?? $settings->timeoutSeconds);
    }

    /** Runs the whole check at once. */
    public function run(): CheckResult
    {
        while (($handle = $this->next()) !== null) {
            curl_exec($handle);
            $this->finish(curl_errno($handle));
        }

        return $this->result();
    }

    /** The next request, null when the check is over. */
    public function next(): ?CurlHandle
    {
        if ($this->result !== null) {
            return null;
        }

        try {
            $addresses = ($this->addresses)($this->url->host);
        } catch (CheckFailure $failure) {
            return $this->fail($failure->error, $failure->detail ?? $this->url->host);
        }
        // Looking up the host has no time limit of its own.
        $milliseconds = (int) (($this->deadline - self::now()) * 1000);
        if ($milliseconds < 1) {
            return $this->fail('timeout');
        }

        $this->statusCode = 0;
        $this->location = null;
        $this->isAnswered = false;
        $this->handle = $this->prepare($addresses, $milliseconds);

        return $this->handle;
    }

    /** @param int $curlError from curl_errno() or curl_multi_info_read() */
    public function finish(int $curlError): void
    {
        $this->seconds += (float) curl_getinfo($this->handle, CURLINFO_TOTAL_TIME);
        $this->rememberConnection();

        // The transfer is cut off on purpose after the headers, which curl reports as an error.
        if (!$this->isAnswered) {
            $message = curl_error($this->handle);
            $this->fail(
                self::CURL_ERRORS[$curlError] ?? 'other',
                $message !== '' ? $message : curl_strerror($curlError),
            );
            return;
        }

        $isRedirect = in_array($this->statusCode, self::REDIRECT_CODES, true) && $this->location !== null;
        if ($isRedirect && $this->settings->isFollowingRedirects) {
            $this->follow((string) $this->location);
            return;
        }

        $isExpected = StatusCodes::contains($this->settings->expectedStatuses, $this->statusCode);
        $this->end($isExpected, $isExpected ? null : 'status');
    }

    public function result(): CheckResult
    {
        return $this->result ?? throw new \LogicException('The check is not finished.');
    }

    /** @param list<string> $addresses */
    private function prepare(array $addresses, int $milliseconds): CurlHandle
    {
        // A new handle each time, so that no cached address or open connection is used again.
        $curl = curl_init((string) $this->url);
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            // A proxy from the environment would look up the host again.
            CURLOPT_PROXY => '',
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_HEADERFUNCTION => fn (CurlHandle $curl, string $line): int => $this->readHeader($line),
            CURLOPT_WRITEFUNCTION => static fn (CurlHandle $curl, string $chunk): int => 0,
        ]);

        match ($this->method) {
            'HEAD' => curl_setopt($curl, CURLOPT_NOBODY, true),
            'POST' => curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '']),
            default => null,
        };
        if ($this->isSendingCredentials) {
            $this->addCredentials($curl);
        }
        if ($addresses !== []) {
            $this->pin($curl, $addresses);
        }

        return $curl;
    }

    private function addCredentials(CurlHandle $curl): void
    {
        $credentials = $this->settings->credentials;
        if ($credentials->username !== null) {
            curl_setopt_array($curl, [
                CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
                CURLOPT_USERNAME => $credentials->username,
                CURLOPT_PASSWORD => (string) $credentials->password,
            ]);
        }
        if ($credentials->headers !== []) {
            curl_setopt($curl, CURLOPT_HTTPHEADER, array_map(
                static fn (string $name, string $value): string => "{$name}: {$value}",
                array_map(strval(...), array_keys($credentials->headers)),
                $credentials->headers,
            ));
        }
    }

    /**
     * Allows a connection to these addresses only.
     *
     * @param list<string> $addresses
     */
    private function pin(CurlHandle $curl, array $addresses): void
    {
        if (!$this->url->isIpAddress()) {
            $list = array_map(static fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip, $addresses);
            curl_setopt($curl, CURLOPT_RESOLVE, ["{$this->url->host}:{$this->url->port}:" . implode(',', $list)]);
        }

        // Second line of defence: looks at the real connection before the request is sent.
        // Missing in libcurl before 7.80.
        if (defined('CURLOPT_PREREQFUNCTION')) {
            $allowed = array_map(inet_pton(...), $addresses);
            curl_setopt(
                $curl,
                CURLOPT_PREREQFUNCTION,
                static fn (CurlHandle $curl, string $ip): int => in_array(@inet_pton($ip), $allowed, true)
                    ? CURL_PREREQFUNC_OK
                    : CURL_PREREQFUNC_ABORT,
            );
        }
    }

    /** Any other return value than the length of the line ends the transfer. */
    private function readHeader(string $line): int
    {
        if (preg_match('~\AHTTP/[0-9.]+ ([0-9]{3})~', $line, $matches) === 1) {
            $this->statusCode = (int) $matches[1];
            $this->location = null;
        } elseif (preg_match('/\ALocation:(.*)/is', $line, $matches) === 1) {
            $this->location ??= trim($matches[1]);
        } elseif (trim($line) === '' && $this->statusCode >= 200) {
            $this->isAnswered = true;
            return 0;
        }

        return strlen($line);
    }

    private function follow(string $location): void
    {
        if (++$this->redirects > self::MAX_REDIRECTS) {
            $this->fail('redirects');
            return;
        }

        try {
            $url = $this->url->resolve($location);
        } catch (CheckFailure) {
            $this->fail('redirect_target');
            return;
        }
        // Never sent again after leaving the origin, not even when a redirect leads back.
        if ($url->origin() !== $this->settings->url->origin()) {
            $this->isSendingCredentials = false;
        }
        if ($this->method === 'POST' && $this->statusCode < 307) {
            $this->method = 'GET';
        }
        $this->url = $url;
    }

    private function rememberConnection(): void
    {
        $connected = (float) curl_getinfo($this->handle, CURLINFO_CONNECT_TIME);
        $encrypted = (float) curl_getinfo($this->handle, CURLINFO_APPCONNECT_TIME);
        if ($this->redirects === 0 && $connected > 0) {
            $this->connectMs = (int) round($connected * 1000);
            $this->tlsMs = $encrypted > 0 ? (int) round(($encrypted - $connected) * 1000) : null;
        }
    }

    private function fail(string $error, ?string $detail = null): null
    {
        $this->end(false, $error, $detail);

        return null;
    }

    private function end(bool $isOk, ?string $error, ?string $detail = null): void
    {
        $this->result = new CheckResult(
            $isOk,
            $this->seconds > 0 ? (int) round($this->seconds * 1000) : null,
            $this->statusCode > 0 ? $this->statusCode : null,
            $error,
            $detail,
            $this->connectMs,
            $this->tlsMs,
        );
    }

    private static function now(): float
    {
        return hrtime(true) / 1e9;
    }
}
