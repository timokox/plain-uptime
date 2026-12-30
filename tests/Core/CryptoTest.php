<?php

declare(strict_types=1);

use App\Core\Crypto;

return [
    'a value survives the round trip' => function (): void {
        $crypto = new Crypto(TEST_KEY);
        foreach (['', 'secret', "Pässwörd\0" . str_repeat('x', 5000)] as $plain) {
            assertSame($plain, $crypto->decrypt($crypto->encrypt($plain, 'a'), 'a'));
        }
    },

    'the same value looks different every time and never contains the plain text' => function (): void {
        $crypto = new Crypto(TEST_KEY);
        $first = $crypto->encrypt('secret', 'a');
        assertTrue($first !== $crypto->encrypt('secret', 'a'));
        assertTrue(!str_contains((string) base64_decode($first, true), 'secret'));
    },

    'another key, another purpose and changed values are refused' => function (): void {
        $crypto = new Crypto(TEST_KEY);
        $value = $crypto->encrypt('secret', 'a');
        assertSame(null, (new Crypto(strrev(TEST_KEY)))->decrypt($value, 'a'));
        assertSame(null, $crypto->decrypt($value, 'b'));

        $bytes = (string) base64_decode($value, true);
        foreach ([0, 12, strlen($bytes) - 1] as $position) {
            $changed = $bytes;
            $changed[$position] = chr(ord($changed[$position]) ^ 1);
            assertSame(null, $crypto->decrypt(base64_encode($changed), 'a'), "byte $position");
        }
        foreach (['', '???', 'c2hvcnQ='] as $invalid) {
            assertSame(null, $crypto->decrypt($invalid, 'a'));
        }
    },

    'a missing key is an error' => function (): void {
        assertThrows(RuntimeException::class, fn () => new Crypto(''));
    },
];
