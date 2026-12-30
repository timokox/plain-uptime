<?php

declare(strict_types=1);

namespace App\Core;

/** Compares IP addresses with networks such as "10.0.0.0/8". */
final class IpNetwork
{
    /** @param list<string> $networks */
    public static function isInAny(string $address, array $networks): bool
    {
        return array_any($networks, static fn (string $network): bool => self::isIn($address, $network));
    }

    private static function isIn(string $address, string $network): bool
    {
        [$base, $prefix] = [...explode('/', $network, 2), null];
        $addressBytes = self::bytes($address);
        $baseBytes = self::bytes($base);
        if ($addressBytes === null || $baseBytes === null || strlen($addressBytes) !== strlen($baseBytes)) {
            return false;
        }

        $length = strlen($baseBytes) * 8;
        if ($prefix !== null && (!ctype_digit($prefix) || (int) $prefix > $length)) {
            return false;
        }
        $bits = (int) ($prefix ?? $length);
        $mask = str_pad(
            str_repeat("\xff", intdiv($bits, 8)) . ($bits % 8 === 0 ? '' : chr(0xff << (8 - $bits % 8) & 0xff)),
            strlen($baseBytes),
            "\0",
        );

        return ($addressBytes & $mask) === ($baseBytes & $mask);
    }

    /** Binary form; IPv4 addresses written as IPv6 ("::ffff:192.0.2.1") become plain IPv4. */
    public static function bytes(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $bytes = inet_pton($address);

        return str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff") ? substr($bytes, 12) : $bytes;
    }
}
