<?php

declare(strict_types=1);

namespace App\Checks;

/**
 * An address to check, taken apart and put together again. curl gets only the result, so that both
 * agree on the host: curl reads "2130706433" as 127.0.0.1, and with "host." it skips CURLOPT_RESOLVE.
 */
final readonly class TargetUrl
{
    public const int MAX_LENGTH = 2048;

    private function __construct(
        public string $scheme,
        /** Lower case, IPv6 without brackets. */
        public string $host,
        public int $port,
        public string $pathAndQuery,
    ) {}

    /** @throws CheckFailure "url_invalid", "url_scheme", "url_credentials" or "url_host" */
    public static function parse(string $url): self
    {
        if (strlen($url) > self::MAX_LENGTH || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            throw new CheckFailure('url_invalid');
        }
        if (preg_match('~\Ahttps?://~i', $url) !== 1) {
            throw new CheckFailure('url_scheme');
        }
        preg_match('~\A(https?)://([^/?#]*)([^#]*)~i', $url, $parts);
        [, $scheme, $authority, $pathAndQuery] = $parts;
        if (str_contains($authority, '@')) {
            throw new CheckFailure('url_credentials');
        }
        if (preg_match('/\A(\[[0-9a-f:.]+\]|[^:\[\]]+)(?::([0-9]{1,5}))?\z/i', $authority, $parts) !== 1) {
            throw new CheckFailure('url_host');
        }

        $scheme = strtolower($scheme);
        $port = (int) ($parts[2] ?? ($scheme === 'https' ? 443 : 80));
        if ($port < 1 || $port > 65535) {
            throw new CheckFailure('url_invalid');
        }

        $target = new self(
            $scheme,
            self::host($parts[1]),
            $port,
            (str_starts_with($pathAndQuery, '/') ? '' : '/') . self::encode($pathAndQuery),
        );
        // Encoding makes the address longer, and the result has to pass this check again later.
        if (strlen((string) $target) > self::MAX_LENGTH) {
            throw new CheckFailure('url_invalid');
        }

        return $target;
    }

    /**
     * A host without scheme, port and path. IPv6 may come without brackets.
     *
     * @throws CheckFailure "url_host"
     */
    public static function parseHost(string $host): string
    {
        $isIpv6 = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (!$isIpv6 && preg_match('/\A(?:\[[0-9a-f:.]+\]|[a-z0-9_.-]+)\z/i', $host) !== 1) {
            throw new CheckFailure('url_host');
        }

        return self::host($isIpv6 ? "[{$host}]" : $host);
    }

    /**
     * The target of a redirect, which may be relative to this address.
     *
     * @throws CheckFailure
     */
    public function resolve(string $location): self
    {
        $location = str_replace(' ', '%20', trim($location));
        $path = explode('?', $this->pathAndQuery, 2)[0];

        return self::parse(match (true) {
            preg_match('~\A[a-z][a-z0-9+.-]*:~i', $location) === 1 => $location,
            str_starts_with($location, '//') => "{$this->scheme}:{$location}",
            str_starts_with($location, '/') => $this->origin() . $location,
            str_starts_with($location, '?') => $this->origin() . $path . $location,
            $location === '', str_starts_with($location, '#') => (string) $this,
            default => $this->origin() . substr($path, 0, (int) strrpos($path, '/') + 1) . $location,
        });
    }

    /** Scheme, host and port. Credentials are only ever sent to the origin they were entered for. */
    public function origin(): string
    {
        $isDefaultPort = $this->port === ($this->scheme === 'https' ? 443 : 80);

        return "{$this->scheme}://{$this->bracketedHost()}" . ($isDefaultPort ? '' : ":{$this->port}");
    }

    public function isIpAddress(): bool
    {
        return filter_var($this->host, FILTER_VALIDATE_IP) !== false;
    }

    public function __toString(): string
    {
        return $this->origin() . $this->pathAndQuery;
    }

    private function bracketedHost(): string
    {
        return str_contains($this->host, ':') ? "[{$this->host}]" : $this->host;
    }

    private static function host(string $host): string
    {
        if ($host[0] === '[') {
            $bytes = @inet_pton(trim($host, '[]'));
            return $bytes === false ? throw new CheckFailure('url_host') : (string) inet_ntop($bytes);
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $host;
        }

        $host = strtolower(str_ends_with($host, '.') ? substr($host, 0, -1) : $host);
        $label = '[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?';
        // A number at the end means that curl would read the host as an unusual form of an IPv4 address.
        $isName = strlen($host) <= 253
            && preg_match("/\\A{$label}(?:\\.{$label})*\\z/", $host) === 1
            && preg_match('/(?:\A|\.)(?:[0-9]+|0x[0-9a-f]*)\z/', $host) !== 1;

        return $isName ? $host : throw new CheckFailure('url_host');
    }

    /** Browsers show unencoded umlauts in the path, servers expect them encoded. */
    private static function encode(string $pathAndQuery): string
    {
        return (string) preg_replace_callback(
            '/[\x80-\xff]/',
            static fn (array $match): string => rawurlencode($match[0]),
            $pathAndQuery,
        );
    }
}
