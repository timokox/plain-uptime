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

    'a closed session keeps its data and opens again' => fn () => withSession(function (Session $session): void {
        $session->close();
        $session->set('name', 'value');
        $session->close();
        assertSame(PHP_SESSION_NONE, session_status());
        assertSame('value', $session->get('name'));
    }),

    'an own directory is created and cleaned up by PHP' => function (): void {
        withTempDir(function (string $directory): void {
            (new Session('', false, "{$directory}/sessions"))->set('name', 'value');
            assertSame(1, count(glob("{$directory}/sessions/sess_*")));
            assertSame(0700, fileperms("{$directory}/sessions") & 0777);
            assertSame('1', ini_get('session.gc_probability'));
            assertSame((string) Session::IDLE_SECONDS, ini_get('session.gc_maxlifetime'));
            session_destroy();
            $_SESSION = [];
        });
    },

    'a restart changes the ID and forgets everything' => fn () => withSession(function (Session $session): void {
        assertSame(false, $session->exists());
        $session->set('name', 'value');
        assertSame(true, $session->exists());
        $id = session_id();
        $session->restart();
        assertTrue($id !== session_id());
        assertSame(null, $session->get('name'));
    }),

    'the cookie is limited to the base path and works without HTTPS' => function () use ($cookieParams): void {
        $params = $cookieParams('/my site', false);
        assertSame('/my%20site', $params['path']);
        assertSame(false, $params['secure']);
    },

    'an invented session ID counts as no session' => fn () => withTempDir(function (string $directory): void {
        $session = new Session('', false, $directory);
        try {
            foreach (['invented' => false, '../x' => false, 'real' => true] as $id => $isExpected) {
                $_COOKIE['app_session'] = $id;
                touch("{$directory}/sess_real");
                assertSame($isExpected, $session->exists(), $id);
            }
        } finally {
            unset($_COOKIE['app_session']);
        }
    }),
];
