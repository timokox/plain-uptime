<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Session;

/** Runs $test with a new session whose file is stored in a temporary directory. */
$withSession = static fn (callable $test) => withTempDir(function (string $directory) use ($test): void {
    ini_set('session.save_path', $directory);
    session_id(session_create_id());
    try {
        $test(new Csrf(new Session('', false)));
    } finally {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
    }
});

return [
    'the token is random and stays the same within a session' => function () use ($withSession): void {
        $tokens = [];
        foreach ([1, 2] as $_) {
            $withSession(function (Csrf $csrf) use (&$tokens): void {
                $token = $csrf->token();
                assertSame(1, preg_match('/\A[0-9a-f]{64}\z/', $token));
                assertSame($token, $csrf->token());
                $tokens[] = $token;
            });
        }
        assertTrue($tokens[0] !== $tokens[1]);
    },

    'accepts the token from the form or the header' => fn () => $withSession(function (Csrf $csrf): void {
        $token = $csrf->token();
        assertSame(true, $csrf->isValid(['_token' => $token], []));
        assertSame(true, $csrf->isValid([], ['HTTP_X_CSRF_TOKEN' => $token]));
    }),

    'rejects missing, wrong and malformed tokens' => fn () => $withSession(function (Csrf $csrf): void {
        $token = $csrf->token();
        assertSame(false, $csrf->isValid([], []));
        assertSame(false, $csrf->isValid(['_token' => ''], []));
        assertSame(false, $csrf->isValid(['_token' => 'wrong'], []));
        assertSame(false, $csrf->isValid(['_token' => [$token]], []));
        assertSame(false, $csrf->isValid(['_token' => 'wrong'], ['HTTP_X_CSRF_TOKEN' => $token]));
    }),

    'rejects everything while the session has no token' => fn () => $withSession(function (Csrf $csrf): void {
        assertSame(false, $csrf->isValid(['_token' => ''], []));
        assertSame(false, $csrf->isValid(['_token' => 'guess'], []));
    }),
];
