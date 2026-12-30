<?php

declare(strict_types=1);

use App\Core\Crypto;
use App\Core\Db;
use App\Notify\EmailChannel;
use App\Notify\Mailer;
use App\Notify\MailForm;
use App\Notify\MailSettings;
use App\Notify\MailStore;
use App\Notify\Message;
use App\Repos\SettingsRepo;

$post = [
    'base_url' => 'https://Status.example.org/sub/', 'from' => 'alarm@example.org', 'host' => 'smtp.example.org',
    'port' => '465', 'encryption' => 'tls', 'username' => 'alarm', 'password' => 'secret',
];
$stored = new MailSettings('alarm@example.org', 'smtp.example.org', 465, 'tls', 'alarm', 'secret');
$message = new Message('monitor.down', 'Ausfall: <Shöp>', "Zeile 1\nZeile <2>", 1, 'https://s.example/?a=1&b=2');

return [
    'valid mail settings are accepted' => function () use ($post, $stored): void {
        $result = MailForm::validate($post, null);
        assertSame([[], 'https://status.example.org/sub'], [$result['errors'], $result['input']['base_url']]);
        assertSame(get_object_vars($stored), get_object_vars($result['mail']));
        assertSame(false, array_key_exists('password', $result['input']));
    },

    'without a server the other SMTP fields do not matter' => function () use ($post): void {
        $mail = MailForm::validate([...$post, 'host' => '', 'port' => 'x'], null)['mail'];
        assertSame(['alarm@example.org', '', ''], [$mail->from, $mail->host, $mail->password]);
    },

    'damaged mail settings are refused' => function () use ($post): void {
        $errors = static fn (array $changes): array => array_keys(MailForm::validate([...$post, ...$changes], null)['errors']);
        foreach (['tls://a.example', 'a.example:25', 'a;b', 'a b'] as $host) {
            assertSame(['host'], $errors(['host' => $host]));
        }
        assertSame(['port'], $errors(['port' => '70000']));
        assertSame(['base_url'], $errors(['base_url' => 'https://example.org/?a']));
        assertSame(['from'], $errors(['from' => "a@example.org\r\nBcc: b@example.org"]));
        assertSame(['encryption'], $errors(['encryption' => 'x']));
        assertSame(['password'], $errors(['password' => '']));
    },

    'an empty password is only kept for the same server' => function () use ($post, $stored): void {
        $validate = static fn (array $changes): array => MailForm::validate([...$post, 'password' => '', ...$changes], $stored);
        assertSame('secret', $validate(['from' => 'other@example.org'])['mail']->password);
        foreach ([['host' => 'evil.example'], ['port' => '25'], ['encryption' => 'none']] as $changes) {
            assertSame(['password' => 'mail.error.password_again'], $validate($changes)['errors']);
        }
        assertSame('', $validate(['host' => 'evil.example', 'username' => ''])['mail']->password);
    },

    'mail settings are stored encrypted' => fn () => withMigratedDb(function (Db $db) use ($stored): void {
        $settings = new SettingsRepo($db);
        $store = new MailStore($settings, new Crypto(TEST_KEY));
        assertSame([null, false], [$store->read(), $store->isUnreadable()]);
        $store->save($stored);
        assertSame(false, str_contains((string) $settings->get('mail'), 'secret'));
        assertSame(get_object_vars($stored), get_object_vars($store->read()));
        assertSame(true, (new MailStore($settings, new Crypto(strrev(TEST_KEY))))->isUnreadable());
    }),

    'PHPMailer gets the right settings and an escaped text' => function () use ($stored, $message): void {
        $mail = (new Mailer('Test'))->build($stored, ['a@example.org', 'b@example.org'], $message, 7);
        assertSame(['smtp', 'smtp.example.org', 465, 'ssl', true, 'alarm', 'secret', 7, false], [
            $mail->Mailer, $mail->Host, $mail->Port, $mail->SMTPSecure, $mail->SMTPAuth, $mail->Username, $mail->Password,
            $mail->Timeout, $mail->SMTPAutoTLS,
        ]);
        assertSame(['a@example.org', 'b@example.org'], array_column($mail->getToAddresses(), 0));
        assertTrue(str_contains($mail->Body, '&lt;Shöp&gt;') && str_contains($mail->Body, 'a=1&amp;b=2'));
        assertSame("Zeile 1\nZeile <2>\n\nhttps://s.example/?a=1&b=2", $mail->AltBody);
        $plain = (new Mailer('Test'))->build(new MailSettings('a@example.org'), ['b@example.org'], $message, 7);
        assertSame(['mail', false], [$plain->Mailer, $plain->SMTPAuth]);
    },

    'recipients may be separated in several ways' => fn () => withMigratedDb(function (Db $db): void {
        $channel = new EmailChannel(new MailStore(new SettingsRepo($db), new Crypto(TEST_KEY)), new Mailer('Test'));
        $recipients = ['recipients' => 'a@example.org; b@example.org,a@example.org  c@example.org'];
        assertSame([], $channel->validate($recipients));
        assertSame('a@example.org, b@example.org, c@example.org', $channel->describe($recipients));
        foreach (['a@example.org, b', ',', implode(',', array_map(fn (int $i): string => "a{$i}@example.org", range(1, 21)))] as $bad) {
            assertSame(['recipients' => 'channels.error.recipients'], $channel->validate(['recipients' => $bad]));
        }
    }),
];
