<?php

declare(strict_types=1);

namespace App\Core;

final readonly class Request
{
    public function __construct(
        public string $method,
        public string $path,
        public string $basePath,
    ) {}

    /**
     * @param array<string, mixed> $server usually $_SERVER
     * @param array<string, mixed> $get usually $_GET
     */
    public static function fromGlobals(array $server, array $get): self
    {
        $uriPath = self::uriPath((string) ($server['REQUEST_URI'] ?? '/'));
        $basePath = self::basePath((string) ($server['SCRIPT_NAME'] ?? '/index.php'), $uriPath);

        $route = $get['r'] ?? null;
        $path = is_string($route)
            ? $route
            : self::withoutPrefix(self::withoutPrefix($uriPath, $basePath), '/index.php');

        return new self(
            strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET')),
            '/' . trim($path, '/'),
            $basePath,
        );
    }

    /**
     * The forwarded header is set by proxies that handle HTTPS themselves. Visitors can fake it,
     * which at most makes their own cookies or links useless.
     *
     * @param array<string, mixed> $server
     */
    public static function isHttps(array $server): bool
    {
        $https = strtolower((string) ($server['HTTPS'] ?? ''));
        $forwarded = strtolower(trim(explode(',', (string) ($server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));

        return ($https !== '' && $https !== 'off') || $forwarded === 'https';
    }

    /**
     * Scheme, host and port of the request, such as "https://example.org:8443".
     *
     * @param array<string, mixed> $server
     * @return string|null null when the Host header is not a plain host name or IP address
     */
    public static function origin(array $server): ?string
    {
        $host = (string) ($server['HTTP_HOST'] ?? '');
        if (preg_match('/\A(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::([0-9]{1,5}))?\z/i', $host, $matches) !== 1) {
            return null;
        }

        $isValidHost = $matches[1][0] === '['
            ? filter_var(trim($matches[1], '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            : filter_var($matches[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
        $port = (int) ($matches[2] ?? 80);
        if (!$isValidHost || $port < 1 || $port > 65535) {
            return null;
        }

        return (self::isHttps($server) ? 'https://' : 'http://') . $host;
    }

    /**
     * IP address and port this server listens on, such as "192.0.2.1:443".
     *
     * @param array<string, mixed> $server
     */
    public static function serverAddress(array $server): string
    {
        // PHP's built-in server may not report its address.
        $address = (string) ($server['SERVER_ADDR'] ?? 'localhost');

        return (str_contains($address, ':') ? "[{$address}]" : $address) . ':' . (int) ($server['SERVER_PORT'] ?? 80);
    }

    /** parse_url() rejects some URIs a client can send (such as "//"), so the path is cut out by hand. */
    private static function uriPath(string $uri): string
    {
        $path = explode('?', $uri, 2)[0];
        // Proxies may send the absolute form "https://host/path".
        $path = (string) preg_replace('#^https?://[^/]*#i', '', $path);

        return '/' . ltrim(rawurldecode($path), '/');
    }

    private static function basePath(string $scriptName, string $uriPath): string
    {
        $directory = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

        // The .htaccess in the project root rewrites into public/ without the visitor seeing it.
        if (str_ends_with($directory, '/public') && !self::hasPrefix($uriPath, $directory)) {
            return substr($directory, 0, -strlen('/public'));
        }

        return $directory;
    }

    /** Compares whole segments: "/sub" is a prefix of "/sub/x", but not of "/subway". */
    private static function hasPrefix(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . '/');
    }

    private static function withoutPrefix(string $path, string $prefix): string
    {
        return self::hasPrefix($path, $prefix) ? substr($path, strlen($prefix)) : $path;
    }
}
