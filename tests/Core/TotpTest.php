<?php

declare(strict_types=1);

use App\Core\Totp;

return [
    'codes match the examples of RFC 6238' => function (): void {
        $secret = Totp::base32('12345678901234567890');
        assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        // The RFC lists eight digits, apps show the last six.
        $examples = [
            59 => '287082', 1_111_111_109 => '081804', 1_111_111_111 => '050471',
            1_234_567_890 => '005924', 2_000_000_000 => '279037', 20_000_000_000 => '353130',
        ];
        foreach ($examples as $time => $code) {
            assertSame($code, Totp::code($secret, intdiv($time, 30)), "at {$time}");
        }
    },

    'accepts the codes right before and after the current one' => function (): void {
        $secret = Totp::newSecret();
        assertSame(1, preg_match('/\A[A-Z2-7]{32}\z/', $secret));
        $code = Totp::code($secret, 100);
        assertSame([null, 100, 100, 100, null], array_map(
            fn (int $step): ?int => Totp::step($secret, $code, $step * 30),
            [98, 99, 100, 101, 102],
        ));
        assertSame(null, Totp::step($secret, '', 3_000));
    },

    'the address cuts long accounts between characters' => function (): void {
        assertSame(
            'otpauth://totp/My%20App:a%40b?secret=ABC&issuer=My%20App',
            Totp::uri('My App', 'a@b', 'ABC', 5),
        );
        assertTrue(str_contains(Totp::uri('X', 'aäb', 'ABC', 6), ':a?'));
    },
];
