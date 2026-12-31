<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Db;
use App\Core\Session;
use App\Core\Signer;
use App\Repos\UserRepo;

/** Runs $test with one user whose password is "correct horse", and a new session. */
$withAuth = static fn (callable $test) => withMigratedDb(function (Db $db) use ($test): void {
    $users = new UserRepo($db);
    $users->create('admin', 'a@example.org', password_hash('correct horse', PASSWORD_BCRYPT, ['cost' => 4]), 'admin', 'en', 1);
    withSession(fn (Session $session) => $test(new Auth($session, $users, new Signer(TEST_KEY)), $users, $session));
});

return [
    'nobody is logged in at first, and asking starts no session' => fn () => $withAuth(
        function (Auth $auth): void {
            assertSame(null, $auth->user(100));
            assertSame(PHP_SESSION_NONE, session_status());
        },
    ),

    'logging in changes the session ID and drops older data' => fn () => $withAuth(
        function (Auth $auth, UserRepo $users, Session $session): void {
            $session->set('_token', 'old');
            $before = session_id();
            $auth->logIn($users->findByUsername('ADMIN'), 100);
            assertTrue($before !== session_id(), 'same session ID');
            assertSame(null, $session->get('_token'));
            assertSame('admin', $auth->user(101)['username']);
            $auth->logOut();
            assertSame(null, $auth->user(102));
        },
    ),

    'a session ends after 12 hours without use' => fn () => $withAuth(function (Auth $auth, UserRepo $users): void {
        $auth->logIn($users->find(1), 0);
        assertTrue($auth->user(43_199) !== null);
        assertTrue($auth->user(43_199 + 43_199) !== null);
        assertSame(null, $auth->user(43_199 + 43_199 + 43_200));
    }),

    'a session ends after seven days even when it is used' => fn () => $withAuth(function (Auth $auth, UserRepo $users): void {
        $auth->logIn($users->find(1), 0);
        for ($now = 40_000; $now < 604_800; $now += 40_000) {
            assertTrue($auth->user($now) !== null, "ended at $now");
        }
        assertSame(null, $auth->user(604_800));
    }),

    'a new password ends sessions that were started with the old one' => fn () => $withAuth(
        function (Auth $auth, UserRepo $users): void {
            $auth->logIn($users->find(1), 0);
            $changed = $auth->changePassword($users->find(1), 'another password');
            assertSame($users->find(1), $changed);
            assertTrue($auth->isPasswordCorrect($changed, 'another password'));
            assertSame(null, $auth->user(1));
        },
    ),

    'unknown users never have a correct password' => fn () => $withAuth(function (Auth $auth, UserRepo $users): void {
        assertSame(true, $auth->isPasswordCorrect($users->find(1), 'correct horse'));
        assertSame(false, $auth->isPasswordCorrect($users->find(1), 'wrong'));
        assertSame(false, $auth->isPasswordCorrect($users->findByUsername('nobody'), 'correct horse'));
    }),

    'waiting for a code is not a login and ends after ten minutes' => fn () => $withAuth(function (Auth $auth, UserRepo $users): void {
        assertSame(null, $auth->userWaitingForCode(0));
        $auth->waitForCode($users->find(1), 0);
        assertSame(null, $auth->user(1));
        assertSame('admin', $auth->userWaitingForCode(599)['username']);
        assertSame(null, $auth->userWaitingForCode(600));
        $auth->changePassword($users->find(1), 'another password');
        assertSame(null, $auth->userWaitingForCode(1));

        $auth->waitForCode($users->find(1), 0);
        $auth->logIn($users->find(1), 1);
        assertSame(null, $auth->userWaitingForCode(2), 'after the login');
    }),
];
