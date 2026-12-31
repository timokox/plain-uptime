<?php

declare(strict_types=1);

use App\Core\Db;
use App\Core\LoginThrottle;
use App\Core\PasswordReset;
use App\Core\Signer;
use App\Repos\LoginAttemptRepo;
use App\Repos\PasswordResetRepo;
use App\Repos\UserRepo;

$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test): void {
    $users = new UserRepo($db);
    $users->create('admin', 'Admin@example.org', 'hash', UserRepo::ROLE_ADMIN, 'en', 0);
    $test(new PasswordReset(new PasswordResetRepo($db), $users, new Signer(TEST_KEY)), $db, $users);
});

return [
    'a token is made for a known address and stored only as a hash' => fn () => $with(function (PasswordReset $reset, Db $db): void {
        $reset->request('admin@EXAMPLE.org', 100);
        assertSame(null, $db->value('SELECT token_hash FROM password_resets'));
        ['user' => $user, 'token' => $token] = $reset->next(160);
        assertSame(['Admin@example.org', 1], [$user['email'], preg_match('/\A[0-9a-f]{64}\z/', $token)]);
        assertSame(hash('sha256', $token), $db->value('SELECT token_hash FROM password_resets'));
        assertSame(false, str_contains(json_encode($db->all('SELECT * FROM password_resets')), $token));
    }),

    'a request for an unknown address looks the same until the cron job drops it' => fn () => $with(function (PasswordReset $reset, Db $db): void {
        $reset->request('nobody@example.org', 100);
        $reset->request('admin@example.org', 100);
        $rows = $db->all('SELECT created_at, attempts, sent_at, user_id, token_hash, password_proof, expires_at FROM password_resets');
        assertSame($rows[0], $rows[1]);
        assertSame(true, $reset->isWaiting(160));
        assertSame(['admin@example.org'], array_column($db->all('SELECT email FROM password_resets'), 'email'));
        $db->run('DELETE FROM password_resets');
        $reset->request('nobody@example.org', 100);
        assertSame([false, null], [$reset->isWaiting(160), $reset->next(160)]);
    }),

    'looking at the token does not use it up, setting the password does' => fn () => $with(function (PasswordReset $reset): void {
        $reset->request('admin@example.org', 0);
        $token = $reset->next(0)['token'];
        assertSame(['admin', 'admin'], [$reset->user($token, 10)['username'], $reset->user($token, 20)['username']]);
        assertSame('admin', $reset->redeem($token, 30)['username']);
        assertSame([null, null], [$reset->redeem($token, 30), $reset->user($token, 30)]);
        assertSame(null, $reset->user('', 30));
    }),

    'a token expires after 60 minutes' => fn () => $with(function (PasswordReset $reset): void {
        $reset->request('admin@example.org', 0);
        $token = $reset->next(100)['token'];
        assertSame('admin', $reset->user($token, 3_699)['username']);
        assertSame([null, null], [$reset->user($token, 3_700), $reset->redeem($token, 3_700)]);
    }),

    'a changed password ends every link' => fn () => $with(function (PasswordReset $reset, Db $db, UserRepo $users): void {
        $reset->request('admin@example.org', 0);
        ['id' => $id, 'token' => $token] = $reset->next(0);
        $reset->markSent($id, 0);
        $reset->request('admin@example.org', 5);
        $second = $reset->next(5)['token'];
        assertSame('admin', $reset->user($token, 10)['username'], 'an older link stays valid');
        $users->setPasswordHash(1, 'new');
        assertSame([null, null, null], [$reset->user($token, 10), $reset->user($second, 10), $reset->redeem($token, 10)]);
    }),

    'a changed address ends every link' => fn () => $with(function (PasswordReset $reset, Db $db, UserRepo $users): void {
        $reset->request('admin@example.org', 0);
        $token = $reset->next(0)['token'];
        $users->setAccount(1, 'boss', 'new@example.org');
        assertSame([null, null], [$reset->user($token, 10), $reset->redeem($token, 10)]);
        assertSame(['boss', 'new@example.org'], array_values($db->one('SELECT username, email FROM users')));
    }),

    'waiting requests are not doubled, tried five times and dropped after an hour' => fn () => $with(function (PasswordReset $reset, Db $db): void {
        $reset->request('admin@example.org', 0);
        $reset->request('ADMIN@example.org', 1);
        assertSame(1, $db->value('SELECT COUNT(*) FROM password_resets'));
        $tokens = array_map(fn (int $now): ?string => $reset->next($now)['token'] ?? null, [0, 60, 120, 180, 240, 300]);
        assertSame([5, null], [count(array_unique(array_filter($tokens))), $tokens[5]]);
        assertSame([null, 'admin'], [$reset->user($tokens[0], 300), $reset->user($tokens[4], 300)['username']]);
        $db->run('DELETE FROM password_resets');
        $reset->request('admin@example.org', 0);
        assertSame([true, false], [$reset->isWaiting(3_599), $reset->isWaiting(3_600)]);
    }),

    'requests are limited per mailbox and per network' => fn () => withMigratedDb(function (Db $db): void {
        $throttle = new LoginThrottle(new LoginAttemptRepo($db), new Signer(TEST_KEY));
        $allowed = static function (callable $email, callable $address) use ($throttle): int {
            $count = 0;
            while ($count < 20 && $throttle->reserve($throttle->resetLimits($email($count), $address($count)), 100) === null) {
                $count++;
            }
            return $count;
        };
        assertSame(3, $allowed(fn (int $i): string => $i % 2 ? 'A@example.org' : 'a@example.org', fn (int $i): string => "192.0.2.{$i}"));
        assertSame(5, $allowed(fn (int $i): string => "b{$i}@example.org", fn (): string => '198.51.100.1'));
        assertSame(null, $throttle->reserve($throttle->resetLimits('a@example.org', '192.0.2.99'), 1_000));
    }),
];
