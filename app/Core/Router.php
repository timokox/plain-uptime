<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable, isPublic: bool}> */
    private array $routes = [];

    /**
     * Every route needs a login unless it is marked as public.
     *
     * @param callable(array<string, string>): string $handler
     */
    public function get(string $pattern, callable $handler, bool $isPublic = false): void
    {
        $this->add('GET', $pattern, $handler, $isPublic);
    }

    /** @param callable(array<string, string>): string $handler */
    public function post(string $pattern, callable $handler, bool $isPublic = false): void
    {
        $this->add('POST', $pattern, $handler, $isPublic);
    }

    /** Whether the page that dispatch() would open is public. Unknown paths and methods are not. */
    public function isPublic(Request $request): bool
    {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['regex'], $request->path) === 1) {
                return $route['isPublic'];
            }
        }

        return false;
    }

    /** @throws HttpException 404 for unknown paths, 405 for known paths with another method */
    public function dispatch(Request $request): string
    {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $allowed = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }
            if ($route['method'] === $method) {
                return ($route['handler'])(array_filter($matches, is_string(...), ARRAY_FILTER_USE_KEY));
            }
            $allowed[] = $route['method'] === 'GET' ? 'GET, HEAD' : $route['method'];
        }

        if ($allowed !== []) {
            throw new HttpException(405, ['Allow' => implode(', ', array_unique($allowed))]);
        }

        throw new HttpException(404);
    }

    private function add(string $method, string $pattern, callable $handler, bool $isPublic): void
    {
        $this->routes[] = [
            'method' => $method,
            'regex' => self::compile($pattern),
            'handler' => $handler,
            'isPublic' => $isPublic,
        ];
    }

    /** Turns "/monitors/{id}" into a regular expression; everything outside the braces is literal. */
    private static function compile(string $pattern): string
    {
        // With the captured names included, odd positions are placeholder names.
        $parts = preg_split('#\{([a-zA-Z_]\w*)\}#', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';

        foreach ($parts as $index => $part) {
            $regex .= $index % 2 === 1 ? "(?<{$part}>[^/]+)" : preg_quote($part, '#');
        }

        return "#^{$regex}\\z#";
    }
}
