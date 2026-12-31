<?php

declare(strict_types=1);

namespace App\Core;

use SensitiveParameter;

/** One-time codes from an authenticator app (RFC 6238) with the settings that every app supports. */
final class Totp
{
    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const int SECRET_BYTES = 20;
    private const int STEP_SECONDS = 30;
    private const int DIGITS = 6;
    /** Clocks may differ, so the codes right before and after the current one count as well. */
    private const int TOLERATED_STEPS = 1;

    /** @return string new secret in the form that apps expect */
    public static function newSecret(): string
    {
        return self::base32(random_bytes(self::SECRET_BYTES));
    }

    /** @return int|null time step of the code, null when it is wrong */
    public static function step(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $code, int $now): ?int
    {
        $current = intdiv($now, self::STEP_SECONDS);
        $match = null;
        foreach (range($current - self::TOLERATED_STEPS, $current + self::TOLERATED_STEPS) as $step) {
            if (hash_equals(self::code($secret, $step), $code)) {
                $match = $step;
            }
        }

        return $match;
    }

    public static function code(#[SensitiveParameter] string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::fromBase32($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', $hash, $offset)[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /** @param int $maxAccountLength the account is cut to this length, counted in its encoded form */
    public static function uri(string $issuer, string $account, #[SensitiveParameter] string $secret, int $maxAccountLength): string
    {
        while (strlen(rawurlencode($account)) > $maxAccountLength) {
            $account = mb_substr($account, 0, -1);
        }
        $issuer = rawurlencode($issuer);

        return "otpauth://totp/{$issuer}:" . rawurlencode($account) . "?secret={$secret}&issuer={$issuer}";
    }

    public static function base32(#[SensitiveParameter] string $bytes): string
    {
        $bits = implode('', array_map(static fn (string $byte): string => sprintf('%08b', ord($byte)), str_split($bytes)));

        return implode('', array_map(
            static fn (string $chunk): string => self::ALPHABET[bindec(str_pad($chunk, 5, '0'))],
            str_split($bits, 5),
        ));
    }

    private static function fromBase32(#[SensitiveParameter] string $text): string
    {
        $bits = implode('', array_map(
            static fn (string $character): string => sprintf('%05b', strpos(self::ALPHABET, $character)),
            str_split($text),
        ));

        return implode('', array_map(
            static fn (string $byte): string => chr(bindec($byte)),
            str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8),
        ));
    }
}
