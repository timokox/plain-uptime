<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Session;
use App\Core\Signer;
use App\Core\Visitor;

$withSession = static fn (callable $test) => withSession(fn (Session $session) => $test(new Csrf($session)));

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

    'without a session the token belongs to the browser and no session starts' => fn () => withSession(function (Session $session): void {
        $csrf = new Csrf($session, new Visitor(new Signer(TEST_KEY), '', false));
        assertSame(false, $csrf->isValid(['_token' => 'guess'], []), 'unknown browser');
        $token = $csrf->token();
        assertSame($token, $csrf->token());
        assertSame(true, $csrf->isValid(['_token' => $token], []));
        $other = new Csrf($session, new Visitor(new Signer(TEST_KEY), '', false));
        $other->token();
        assertSame(false, $other->isValid(['_token' => $token], []));
        assertSame(PHP_SESSION_NONE, session_status());

        $session->set('name', 'value');
        assertSame(false, $csrf->isValid(['_token' => $token], []), 'a session has a token of its own');
        assertSame(true, $csrf->isValid(['_token' => $csrf->token()], []));
    }),
];
