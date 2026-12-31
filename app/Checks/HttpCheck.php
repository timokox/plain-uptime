<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\PinnedAddress;
use Closure;
use CurlHandle;

/**
 * One check of an HTTP address.
 *
 * Redirects are followed here instead of by curl, because every new address has to be checked first.
 */
final class HttpCheck extends CurlCheck
{
    private const int MAX_REDIRECTS = 5;
    private const array REDIRECT_CODES = [301, 302, 303, 307, 308];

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
    private ?string $contentType = null;
    private bool $isReadingBody = false;
    private string $body = '';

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
        $this->contentType = null;
        $this->isReadingBody = false;
        $this->body = '';
        $this->handle = $this->prepare($addresses, $milliseconds);

        return $this->handle;
    }

    public function finish(int $curlError): void
    {
        $this->seconds += (float) curl_getinfo($this->handle, CURLINFO_TOTAL_TIME);
        $this->rememberConnection();

        // The transfer is cut off on purpose once enough has arrived, which curl reports as an error.
        $isCutOff = !$this->isReadingBody || strlen($this->body) >= Keyword::MAX_BYTES;
        if (!$this->isAnswered || ($curlError !== CURLE_OK && !$isCutOff)) {
            $this->fail(...self::describe($this->handle, $curlError));
            return;
        }

        if ($this->isRedirect()) {
            $this->follow((string) $this->location);
            return;
        }

        $keyword = $this->settings->keyword;
        $error = match (true) {
            !$this->isExpectedStatus() => 'status',
            $keyword === null || $keyword->isFulfilledBy($this->body, $this->contentType) => null,
            default => $keyword->isWanted ? 'keyword_missing' : 'keyword_found',
        };
        $this->end($error === null, $error);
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
            CURLOPT_WRITEFUNCTION => fn (CurlHandle $curl, string $chunk): int => $this->readBody($chunk),
        ]);
        if ($this->settings->keyword !== null) {
            // Some servers compress without being asked. Empty: everything that curl can unpack.
            curl_setopt($curl, CURLOPT_ENCODING, '');
        }

        match ($this->method) {
            'HEAD' => curl_setopt($curl, CURLOPT_NOBODY, true),
            'POST' => curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '']),
            default => null,
        };
        if ($this->isSendingCredentials) {
            $this->addCredentials($curl);
        }
        PinnedAddress::apply($curl, $this->url->host, $this->url->port, $addresses);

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

    /** Any other return value than the length of the line ends the transfer. */
    private function readHeader(string $line): int
    {
        if (preg_match('~\AHTTP/[0-9.]+ ([0-9]{3})~', $line, $matches) === 1) {
            $this->statusCode = (int) $matches[1];
            $this->location = null;
        } elseif (preg_match('/\ALocation:(.*)/is', $line, $matches) === 1) {
            $this->location ??= trim($matches[1]);
        } elseif (preg_match('/\AContent-Type:(.*)/is', $line, $matches) === 1) {
            $this->contentType = trim($matches[1]);
        } elseif (trim($line) === '' && $this->statusCode >= 200) {
            $this->isAnswered = true;
            $this->isReadingBody = $this->settings->keyword !== null && !$this->isRedirect() && $this->isExpectedStatus();
            return $this->isReadingBody ? strlen($line) : 0;
        }

        return strlen($line);
    }

    private function readBody(string $chunk): int
    {
        $this->body .= substr($chunk, 0, Keyword::MAX_BYTES - strlen($this->body));

        return strlen($this->body) < Keyword::MAX_BYTES ? strlen($chunk) : 0;
    }

    private function isRedirect(): bool
    {
        return $this->settings->isFollowingRedirects
            && $this->location !== null
            && in_array($this->statusCode, self::REDIRECT_CODES, true);
    }

    private function isExpectedStatus(): bool
    {
        return StatusCodes::contains($this->settings->expectedStatuses, $this->statusCode);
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
}
