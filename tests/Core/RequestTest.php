<?php

declare(strict_types=1);

use App\Core\Request;

$request = static fn (string $script, string $uri, array $get = [], string $method = 'GET'): Request =>
    Request::fromGlobals(['REQUEST_METHOD' => $method, 'SCRIPT_NAME' => $script, 'REQUEST_URI' => $uri], $get);

$assertRoute = static function (string $basePath, string $path, Request $actual): void {
    assertSame($basePath, $actual->basePath, 'base path');
    assertSame($path, $actual->path, 'path');
};

return [
    'web root is public/' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/', $request('/index.php', '/'));
        $assertRoute('', '/monitors/5', $request('/index.php', '/monitors/5?page=2'));
    },
    'web root is public/ and the route starts with /public' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/public/x', $request('/index.php', '/public/x'));
    },
    'installed in a sub-directory' => function () use ($request, $assertRoute): void {
        $assertRoute('/sub/dir', '/', $request('/sub/dir/index.php', '/sub/dir/'));
        $assertRoute('/sub/dir', '/', $request('/sub/dir/index.php', '/sub/dir'));
        $assertRoute('/sub/dir', '/monitors', $request('/sub/dir/index.php', '/sub/dir/monitors'));
    },
    'sub-directory with an encoded name' => function () use ($request, $assertRoute): void {
        $assertRoute('/my dir', '/monitors', $request('/my dir/index.php', '/my%20dir/monitors'));
    },
    'project root in the web root, rewritten into public/' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/', $request('/public/index.php', '/'));
        $assertRoute('', '/monitors', $request('/public/index.php', '/monitors'));
        $assertRoute('/sub', '/', $request('/sub/public/index.php', '/sub/'));
        $assertRoute('/sub', '/monitors', $request('/sub/public/index.php', '/sub/monitors'));
    },
    'rewritten route that only looks like public/' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/publications', $request('/public/index.php', '/publications'));
    },
    'public/ called directly' => function () use ($request, $assertRoute): void {
        $assertRoute('/public', '/', $request('/public/index.php', '/public/'));
        $assertRoute('/sub/public', '/monitors', $request('/sub/public/index.php', '/sub/public/monitors'));
        $assertRoute('/sub/public', '/', $request('/sub/public/index.php', '/sub/public'));
    },
    'built-in development server' => function () use ($assertRoute): void {
        $actual = Request::fromGlobals([
            'REQUEST_METHOD' => 'GET',
            'SCRIPT_NAME' => '/index.php',
            'PHP_SELF' => '/index.php/monitors/5',
            'PATH_INFO' => '/monitors/5',
            'REQUEST_URI' => '/monitors/5',
        ], []);
        $assertRoute('', '/monitors/5', $actual);
    },
    'index.php in the URL is not part of the path' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/', $request('/index.php', '/index.php'));
        $assertRoute('/sub', '/monitors', $request('/sub/index.php', '/sub/index.php/monitors'));
        $assertRoute('', '/index.phpx', $request('/index.php', '/index.phpx'));
    },
    'parameter r wins over the URI' => function () use ($request, $assertRoute): void {
        $assertRoute('/sub', '/monitors/5', $request('/sub/index.php', '/sub/index.php?r=/monitors/5', ['r' => '/monitors/5']));
        $assertRoute('', '/monitors', $request('/index.php', '/other?r=monitors', ['r' => 'monitors']));
        $assertRoute('', '/', $request('/index.php', '/other?r=', ['r' => '']));
    },
    'parameter r is not decoded twice' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/a%20b', $request('/index.php', '/?r=/a%2520b', ['r' => '/a%20b']));
    },
    'parameter r keeps the base path of a rewritten request' => function () use ($request, $assertRoute): void {
        $assertRoute('/sub', '/x', $request('/sub/public/index.php', '/sub/index.php?r=/x', ['r' => '/x']));
    },
    'array as parameter r is ignored' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/monitors', $request('/index.php', '/monitors?r[]=x', ['r' => ['x']]));
    },
    'malformed URIs do not crash' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/', $request('/index.php', '//'));
        $assertRoute('', '/', $request('/index.php', ''));
        $assertRoute('', '/x:99999999', $request('/index.php', '///x:99999999'));
        $assertRoute('', '/%zz', $request('/index.php', '/%zz'));
        $assertRoute('', "/\xFF", $request('/index.php', '/%FF'));
    },
    'absolute URI' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/monitors', $request('/index.php', 'https://example.org/monitors?x=1'));
    },
    'encoded characters are decoded once' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/a b/ü', $request('/index.php', '/a%20b/%C3%BC'));
        $assertRoute('', '/a%20b', $request('/index.php', '/a%2520b'));
        $assertRoute('', '/a+b?', $request('/index.php', '/a+b%3F'));
    },
    'trailing slash is dropped' => function () use ($request, $assertRoute): void {
        $assertRoute('', '/monitors', $request('/index.php', '/monitors/'));
        $assertRoute('', '/monitors', $request('/index.php', '/?r=/monitors/', ['r' => '/monitors/']));
    },
    'method is upper case, missing server values have defaults' => function () use ($request, $assertRoute): void {
        assertSame('POST', $request('/index.php', '/', [], 'post')->method);
        $actual = Request::fromGlobals([], []);
        assertSame('GET', $actual->method);
        $assertRoute('', '/', $actual);
    },

    'isHttps' => function (): void {
        assertSame(false, Request::isHttps([]));
        assertSame(false, Request::isHttps(['HTTPS' => 'off']));
        assertSame(true, Request::isHttps(['HTTPS' => 'on']));
        assertSame(true, Request::isHttps(['HTTP_X_FORWARDED_PROTO' => 'https, http']));
        assertSame(false, Request::isHttps(['HTTP_X_FORWARDED_PROTO' => 'http']));
    },

    'origin keeps scheme, host and port' => function (): void {
        $hosts = ['example.org', 'localhost:8080', '192.0.2.1', '[2001:db8::1]:8443', 'xn--bcher-kva.example'];
        foreach ($hosts as $host) {
            assertSame('http://' . $host, Request::origin(['HTTP_HOST' => $host]));
        }
        assertSame('https://example.org', Request::origin(['HTTP_HOST' => 'example.org', 'HTTPS' => 'on']));
    },

    'server address comes from the server, not from the Host header' => function (): void {
        $server = ['HTTP_HOST' => 'example.org:81', 'SERVER_PORT' => '443'];
        assertSame('192.0.2.1:443', Request::serverAddress(['SERVER_ADDR' => '192.0.2.1'] + $server));
        assertSame('[2001:db8::1]:443', Request::serverAddress(['SERVER_ADDR' => '2001:db8::1'] + $server));
        assertSame('localhost:443', Request::serverAddress($server));
    },

    'origin rejects anything else in the Host header' => function (): void {
        $hosts = [
            '', 'example.org/path', 'user@example.org', 'example.org:', 'example.org:0', 'example.org:65536',
            'example.org:80:80', 'a b', "example.org\n", 'example..org', '-a.org', '[::1', '[zz]', '::1', 'a?b', 'a#b',
        ];
        foreach ($hosts as $host) {
            assertSame(null, Request::origin(['HTTP_HOST' => $host]), $host);
        }
        assertSame(null, Request::origin([]));
    },
];
