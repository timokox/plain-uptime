<?php

declare(strict_types=1);

use App\Install\InstallForm;

$valid = [
    'username' => 'admin', 'email' => 'admin@example.org', 'language' => 'de',
    'password' => 'correct horse', 'password_repeat' => 'correct horse',
];
$errors = static fn (array $changes): array => InstallForm::validate($changes + $valid)['errors'];

return [
    'accepts valid input and trims everything but the password' => function () use ($valid): void {
        $result = InstallForm::validate([
            'username' => ' admin ', 'email' => " admin@example.org\n",
            'password' => ' correct horse ', 'password_repeat' => ' correct horse ',
        ] + $valid);
        assertSame([], $result['errors']);
        assertSame('admin', $result['values']['username']);
        assertSame('admin@example.org', $result['values']['email']);
        assertSame(' correct horse ', $result['values']['password']);
    },

    'missing fields and arrays are reported, not fatal' => function (): void {
        $expected = [
            'username' => 'install.error.required', 'email' => 'install.error.required',
            'password' => 'install.error.required', 'language' => 'install.error.language',
        ];
        assertSame($expected, InstallForm::validate([])['errors']);
        assertSame($expected, InstallForm::validate(array_fill_keys(
            ['username', 'email', 'password', 'password_repeat', 'language'],
            ['x'],
        ))['errors']);
    },

    'user name' => function () use ($errors): void {
        foreach (['ab', 'two words', 'jörg', '<script>', str_repeat('a', 65)] as $username) {
            assertSame(['username' => 'install.error.username'], $errors(['username' => $username]), $username);
        }
        foreach (['abc', 'a.b-c_d', 'me@example.org', str_repeat('a', 64)] as $username) {
            assertSame([], $errors(['username' => $username]), $username);
        }
    },

    'e-mail address' => function () use ($errors): void {
        foreach (['admin', 'admin@', "a@example.org\nBcc: b@example.org", str_repeat('a', 250) . '@example.org'] as $email) {
            assertSame(['email' => 'install.error.email'], $errors(['email' => $email]), $email);
        }
    },

    'password length counts characters at least and bytes at most' => function () use ($errors): void {
        $check = static fn (string $password): array => $errors(['password' => $password, 'password_repeat' => $password]);
        assertSame(['password' => 'install.error.password_short'], $check('elevenchars'));
        assertSame(['password' => 'install.error.password_short'], $check(str_repeat('ü', 11)));
        assertSame([], $check(str_repeat('ü', 12)));
        assertSame([], $check(str_repeat('a', 72)));
        assertSame(['password' => 'install.error.password_long'], $check(str_repeat('a', 73)));
        assertSame(['password' => 'install.error.password_long'], $check(str_repeat('ü', 37)));
        assertSame(['password' => 'install.error.password_characters'], $check("correct\0horse battery"));
        assertSame(['password' => 'install.error.password_characters'], $check("correct horse \xff"));
    },

    'password repeat and language' => function () use ($errors): void {
        assertSame(['password_repeat' => 'install.error.password_repeat'], $errors(['password_repeat' => 'Correct horse']));
        assertSame(['language' => 'install.error.language'], $errors(['language' => 'fr']));
    },

    'language: explicit choice, then browser, then English' => function (): void {
        assertSame('de', InstallForm::language('de', 'en'));
        assertSame('de', InstallForm::language('fr', 'de-AT,de;q=0.9,en;q=0.8'));
        assertSame('de', InstallForm::language(['en'], 'fr, en;q=0.5, de;q=0.7'));
        assertSame('en', InstallForm::language(null, 'en-GB,en;q=0.9,de;q=0.8'));
        assertSame('en', InstallForm::language(null, 'fr'));
        assertSame('en', InstallForm::language(null, ''));
        assertSame('en', InstallForm::language(null, ';q=,,de;q=0'));
    },
];
