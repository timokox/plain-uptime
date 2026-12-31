<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\PinnedAddress;
use Closure;
use CurlHandle;

/** Opens a connection to a port and closes it again without sending anything. */
final class TcpCheck extends CurlCheck
{
    private ?CurlHandle $handle = null;
    private ?CheckResult $result = null;
    private float $deadline;

    /**
     * @param string $host IPv6 without brackets
     * @param Closure(string): list<string> $addresses see AddressGuard::addresses()
     */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly Closure $addresses,
        int $timeoutSeconds,
    ) {
        $this->deadline = self::now() + $timeoutSeconds;
    }

    public function next(): ?CurlHandle
    {
        if ($this->result !== null) {
            return null;
        }

        try {
            $addresses = ($this->addresses)($this->host);
        } catch (CheckFailure $failure) {
            $this->result = new CheckResult(false, error: $failure->error, detail: $failure->detail ?? $this->host);
            return null;
        }
        $milliseconds = (int) (($this->deadline - self::now()) * 1000);
        if ($milliseconds < 1) {
            $this->result = new CheckResult(false, error: 'timeout');
            return null;
        }

        // The scheme only tells curl to use plain TCP. With CONNECT_ONLY it never sends a request.
        $this->handle = curl_init('http://' . TcpType::join($this->host, $this->port) . '/');
        curl_setopt_array($this->handle, [
            CURLOPT_CONNECT_ONLY => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
            CURLOPT_PROXY => '',
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_NOSIGNAL => true,
        ]);
        PinnedAddress::apply($this->handle, $this->host, $this->port, $addresses);

        return $this->handle;
    }

    public function finish(int $curlError): void
    {
        $milliseconds = (int) round((float) curl_getinfo($this->handle, CURLINFO_CONNECT_TIME) * 1000);
        [$error, $detail] = $curlError === CURLE_OK ? [null, null] : self::describe($this->handle, $curlError);
        $this->result = new CheckResult($error === null, $error === null ? $milliseconds : null, error: $error, detail: $detail);
    }

    public function result(): CheckResult
    {
        return $this->result ?? throw new \LogicException('The check is not finished.');
    }
}
