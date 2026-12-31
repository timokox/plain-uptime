<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\PinnedAddress;
use Closure;
use CurlHandle;
use LogicException;

/** Opens one connection and closes it again without sending a request. */
abstract class ConnectCheck extends CurlCheck
{
    /** The scheme only tells curl whether to encrypt. With CONNECT_ONLY it never sends a request. */
    protected const string SCHEME = 'http';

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

    /** What the finished connection says. */
    abstract protected function evaluate(CurlHandle $handle, int $curlError): CheckResult;

    /** @return array<int, mixed> further options for curl */
    protected function options(): array
    {
        return [];
    }

    final public function next(): ?CurlHandle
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

        $this->handle = curl_init(static::SCHEME . '://' . TcpType::join($this->host, $this->port) . '/');
        curl_setopt_array($this->handle, [
            CURLOPT_CONNECT_ONLY => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_NOSIGNAL => true,
        ] + $this->options());
        PinnedAddress::apply($this->handle, $this->host, $this->port, $addresses);

        return $this->handle;
    }

    final public function finish(int $curlError): void
    {
        $this->result = $this->evaluate($this->handle, $curlError);
    }

    final public function result(): CheckResult
    {
        return $this->result ?? throw new LogicException('The check is not finished.');
    }

    final protected static function milliseconds(CurlHandle $handle, int $timer): int
    {
        return (int) round((float) curl_getinfo($handle, $timer) * 1000);
    }
}
