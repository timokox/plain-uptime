<?php

declare(strict_types=1);

use App\Core\Session;

/** Starts a session with the given settings and returns the cookie parameters in use. */
$cookieParams = static function (string $basePath, bool $isHttps): array {
    $params = [];
    withTempDir(function (string $directory) use ($basePath, $isHttps, &$params): void {
        ini_set('session.save_path', $directory);
        $session = new Session($basePath, $isHttps);
        assertSame(PHP_SESSION_NONE, session_status(), 'started without being used');
        $session->set('name', 'value');
        assertSame('value', $session->get('name'));
        assertSame(null, $session->get('other'));
        $params = session_get_cookie_params() + ['strict' => ini_get('session.use_strict_mode')];
        session_destroy();
        $_SESSION = [];
    });
    return $params;
};

return [
    'starts on first use with safe cookie settings' => function () use ($cookieParams): void {
        $params = $cookieParams('', true);
        assertSame('app_session', session_name());
        assertSame('/', $params['path']);
        assertSame(true, $params['secure']);
        assertSame(true, $params['httponly']);
        assertSame('Lax', $params['samesite']);
        assertSame('1', $params['strict']);
    },

    'the cookie is limited to the base path and works without HTTPS' => function () use ($cookieParams): void {
        $params = $cookieParams('/my site', false);
        assertSame('/my%20site', $params['path']);
        assertSame(false, $params['secure']);
    },
];
