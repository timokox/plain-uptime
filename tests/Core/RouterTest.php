<?php

declare(strict_types=1);

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Router;

$dispatch = static fn (Router $router, string $method, string $path): string =>
    $router->dispatch(new Request($method, $path, ''));

$showParams = static fn (array $params): string => (string) json_encode($params);

return [
    'static route' => function () use ($dispatch): void {
        $router = new Router();
        $router->get('/', static fn (array $params): string => 'home');
        $router->get('/about', static fn (array $params): string => 'about');
        assertSame('home', $dispatch($router, 'GET', '/'));
        assertSame('about', $dispatch($router, 'GET', '/about'));
    },
    'placeholders are passed by name' => function () use ($dispatch, $showParams): void {
        $router = new Router();
        $router->get('/monitors/{id}/checks/{check_id}', $showParams);
        assertSame('{"id":"5","check_id":"a b"}', $dispatch($router, 'GET', '/monitors/5/checks/a b'));
    },
    'placeholder matches exactly one segment' => function () use ($dispatch, $showParams): void {
        $router = new Router();
        $router->get('/monitors/{id}', $showParams);
        foreach (['/monitors', '/monitors/', '/monitors/5/edit'] as $path) {
            assertSame(404, assertThrows(HttpException::class, fn () => $dispatch($router, 'GET', $path))->status, $path);
        }
    },
    'special characters in patterns are literal' => function () use ($dispatch, $showParams): void {
        $router = new Router();
        $router->get('/feed.xml', $showParams);
        $router->get('/a+b#(c)/{id}.json', $showParams);
        assertSame('[]', $dispatch($router, 'GET', '/feed.xml'));
        assertSame('{"id":"7"}', $dispatch($router, 'GET', '/a+b#(c)/7.json'));
        assertThrows(HttpException::class, fn () => $dispatch($router, 'GET', '/feedXxml'));
        assertThrows(HttpException::class, fn () => $dispatch($router, 'GET', "/feed.xml\n"));
    },
    'first matching route wins' => function () use ($dispatch, $showParams): void {
        $router = new Router();
        $router->get('/monitors/new', static fn (array $params): string => 'new');
        $router->get('/monitors/{id}', $showParams);
        assertSame('new', $dispatch($router, 'GET', '/monitors/new'));
    },
    'unknown path is 404 without headers' => function () use ($dispatch): void {
        $exception = assertThrows(HttpException::class, fn () => $dispatch(new Router(), 'GET', '/nope'));
        assertSame(404, $exception->status);
        assertSame([], $exception->headers);
    },
    'wrong method is 405 with Allow' => function () use ($dispatch, $showParams): void {
        $router = new Router();
        $router->get('/both', $showParams);
        $router->post('/both', $showParams);
        $router->post('/post', $showParams);

        $both = assertThrows(HttpException::class, fn () => $dispatch($router, 'DELETE', '/both'));
        assertSame(405, $both->status);
        assertSame(['Allow' => 'GET, HEAD, POST'], $both->headers);

        $post = assertThrows(HttpException::class, fn () => $dispatch($router, 'HEAD', '/post'));
        assertSame(['Allow' => 'POST'], $post->headers);
    },
    'method selects the handler on the same path' => function () use ($dispatch): void {
        $router = new Router();
        $router->get('/form', static fn (array $params): string => 'show');
        $router->post('/form', static fn (array $params): string => 'save');
        assertSame('save', $dispatch($router, 'POST', '/form'));
    },
    'only routes marked as public are public' => function () use ($showParams): void {
        $router = new Router();
        $router->get('/login', $showParams, isPublic: true);
        $router->post('/login', $showParams);
        $router->get('/monitors/{id}', $showParams);
        $router->get('/{page}', $showParams, isPublic: true);
        $isPublic = static fn (string $method, string $path): bool => $router->isPublic(new Request($method, $path, ''));
        assertSame(true, $isPublic('GET', '/login'));
        assertSame(true, $isPublic('HEAD', '/login'));
        assertSame(false, $isPublic('POST', '/login'));
        assertSame(false, $isPublic('GET', '/monitors/1'));
        assertSame(false, $isPublic('GET', '/no/such/page'));
        assertSame(false, $isPublic('DELETE', '/login'));
        assertSame(true, $isPublic('GET', '/other'));
    },
    'HEAD is handled as GET' => function () use ($dispatch): void {
        $router = new Router();
        $router->get('/', static fn (array $params): string => 'home');
        assertSame('home', $dispatch($router, 'HEAD', '/'));
    },
];
