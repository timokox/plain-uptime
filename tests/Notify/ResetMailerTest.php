<?php

declare(strict_types=1);

use App\Core\Crypto;
use App\Core\Db;
use App\Core\PasswordReset;
use App\Core\Signer;
use App\Notify\MailSettings;
use App\Notify\MailStore;
use App\Repos\PasswordResetRepo;
use App\Repos\SettingsRepo;
use App\Repos\UserRepo;

/** Calls $test with a waiting request and mail settings for a server that does not exist. */
$with = static fn (callable $test, bool $hasMail = true) => withMigratedDb(static function (Db $db) use ($test, $hasMail): void {
    $users = new UserRepo($db);
    $users->create('admin', 'admin@example.org', 'hash', UserRepo::ROLE_ADMIN, 'en', 0);
    $settings = new SettingsRepo($db);
    if ($hasMail) {
        (new MailStore($settings, new Crypto(TEST_KEY)))->save(new MailSettings('a@example.org', '127.0.0.1', 1, 'none'));
        $settings->set('base_url', 'https://s.example');
    }
    (new PasswordReset(new PasswordResetRepo($db), $users, new Signer(TEST_KEY)))->request('admin@example.org', 0);
    $test($db, testResetMailer($db));
});

return [
    'a failed e-mail is tried again with the next run, and logged without the address' => fn () => $with(function (Db $db, $mailer): void {
        withTempDir(function (string $directory) use ($db, $mailer): void {
            $log = ini_set('error_log', $directory . '/log');
            foreach ([60, 120] as $now) {
                $mailer->run($now, static fn (): float => 50.0);
            }
            ini_set('error_log', $log);
            assertSame(['attempts' => 2, 'sent_at' => null], $db->one('SELECT attempts, sent_at FROM password_resets'));
            $text = (string) file_get_contents($directory . '/log');
            assertTrue(str_contains($text, 'mail_connect') && !str_contains($text, 'admin@'), $text);
        });
    }),

    'without time or mail settings nothing is tried' => function () use ($with): void {
        $with(function (Db $db, $mailer): void {
            assertSame([12, 10], [$mailer->reserve(60, 50), $mailer->reserve(60, 20)]);
            $mailer->run(60, static fn (): float => 2.5);
            assertSame(0, $db->value('SELECT attempts FROM password_resets'));
        });
        $with(function (Db $db, $mailer): void {
            $mailer->run(60, static fn (): float => 50.0);
            assertSame(0, $db->value('SELECT attempts FROM password_resets'));
        }, false);
    },
];
