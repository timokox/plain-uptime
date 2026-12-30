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
