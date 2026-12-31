<?php

declare(strict_types=1);

use App\Core\Crypto;
use App\Core\Db;
use App\Core\Totp;
use App\Core\TwoFactor;
use App\Repos\TwoFactorRepo;
use App\Repos\UserRepo;

/** Runs $test with a second factor that user 1 has enabled at 3000, the time of step 100. */
$with = static fn (callable $test) => withMigratedDb(function (Db $db) use ($test): void {
    new UserRepo($db)->create('admin', 'a@example.org', 'x', 'admin', 'en', 1);
    $twoFactor = new TwoFactor(new TwoFactorRepo($db), new Crypto(TEST_KEY));
    $secret = Totp::newSecret();
    $test($twoFactor, $secret, $twoFactor->enable(1, $secret, Totp::code($secret, 100), 3_000), $db);
});

return [
    'needs a correct code before it is enabled' => fn () => $with(function (TwoFactor $twoFactor, string $secret, array $codes, Db $db): void {
        assertSame(true, $twoFactor->isEnabled(1));
        assertSame([10, 10], [count(array_unique($codes)), $twoFactor->countRecoveryCodes(1)]);
        $stored = json_encode([$db->all('SELECT * FROM two_factor'), $db->all('SELECT * FROM recovery_codes')]);
        assertSame(false, str_contains($stored, $secret) || str_contains($stored, str_replace('-', '', $codes[0])), 'readable in the database');

        $twoFactor->disable(1);
        assertSame([false, 0], [$twoFactor->isEnabled(1), $twoFactor->countRecoveryCodes(1)]);
        assertSame(null, $twoFactor->enable(1, $secret, '000000x', 3_000));
        assertSame(false, $twoFactor->isEnabled(1));
    }),

    'a code from the app works once' => fn () => $with(function (TwoFactor $twoFactor, string $secret): void {
        assertSame(false, $twoFactor->isCorrect(1, Totp::code($secret, 100), 3_000), 'used for enabling');
        assertSame(true, $twoFactor->isCorrect(1, ' ' . substr_replace(Totp::code($secret, 101), ' ', 3, 0), 3_030));
        assertSame(false, $twoFactor->isCorrect(1, Totp::code($secret, 101), 3_030));
        assertSame(false, $twoFactor->isCorrect(1, '', 3_060));
        assertSame(false, $twoFactor->isCorrect(2, Totp::code($secret, 102), 3_060), 'another user');
    }),

    'a recovery code works once, even with another app_key' => fn () => $with(function (TwoFactor $twoFactor, string $secret, array $codes, Db $db): void {
        assertSame(true, TwoFactor::isRecoveryCode($codes[0]));
        assertSame(true, $twoFactor->isCorrect(1, strtoupper($codes[0]), 3_000));
        assertSame(false, $twoFactor->isCorrect(1, $codes[0], 3_000));
        $otherKey = new TwoFactor(new TwoFactorRepo($db), new Crypto(strrev(TEST_KEY)));
        assertSame(false, $otherKey->isCorrect(1, Totp::code($secret, 101), 3_030));
        assertSame(true, $otherKey->isCorrect(1, $codes[1], 3_000));
        assertSame(8, $twoFactor->countRecoveryCodes(1));

        $new = $twoFactor->renewRecoveryCodes(1);
        assertSame([false, true], [$twoFactor->isCorrect(1, $codes[2], 3_000), $twoFactor->isCorrect(1, $new[0], 3_000)]);
    }),

    'is off as long as its table is missing' => fn () => $with(function (TwoFactor $twoFactor, string $secret, array $codes, Db $db): void {
        $db->run('DROP TABLE recovery_codes');
        $db->run('DROP TABLE two_factor');
        assertSame(false, $twoFactor->isEnabled(1));
        $twoFactor->disable(1);
    }),
];
