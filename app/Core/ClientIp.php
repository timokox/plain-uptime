<?php

declare(strict_types=1);

namespace App\Core;

/** Finds the address of the visitor, also behind reverse proxies the operator trusts. */
final class ClientIp
{
    /**
     * X-Forwarded-For grows from left to right, and everything left of a trusted proxy's own entry
     * can be made up. So it is read from the right, until an address is not a trusted proxy.
     *
     * @param array<string, mixed> $server usually $_SERVER
     * @param list<string> $trustedProxies addresses or networks such as "10.0.0.0/8"
     */
    public static function find(array $server, array $trustedProxies): string
    {
        $address = (string) ($server['REMOTE_ADDR'] ?? '');
        $forwarded = array_map(trim(...), explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')));

        while ($forwarded !== [] && self::isInAny($address, $trustedProxies)) {
            $next = array_pop($forwarded);
            if (filter_var($next, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $address = $next;
        }

        return $address;
    }

    /** Connections usually get a whole /64 of IPv6 addresses, so the network counts as one visitor. */
    public static function network(string $address): string
    {
        $bytes = self::bytes($address);

        return $bytes !== null && strlen($bytes) === 16
            ? inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64'
            : ($bytes === null ? $address : inet_ntop($bytes));
    }

    /** @param list<string> $networks */
    private static function isInAny(string $address, array $networks): bool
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
    private static function bytes(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $bytes = inet_pton($address);

        return str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff") ? substr($bytes, 12) : $bytes;
    }
}
