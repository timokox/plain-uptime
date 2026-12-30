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

        while ($forwarded !== [] && IpNetwork::isInAny($address, $trustedProxies)) {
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
        $bytes = IpNetwork::bytes($address);

        return $bytes !== null && strlen($bytes) === 16
            ? inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64'
            : ($bytes === null ? $address : inet_ntop($bytes));
    }
}
