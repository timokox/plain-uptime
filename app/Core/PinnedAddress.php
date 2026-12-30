<?php

declare(strict_types=1);

namespace App\Core;

use CurlHandle;

/** Allows a curl handle to connect to checked addresses only, see AddressGuard. */
final class PinnedAddress
{
    /** @param list<string> $addresses empty when every address is allowed */
    public static function apply(CurlHandle $curl, string $host, int $port, array $addresses): void
    {
        if ($addresses === []) {
            return;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            $list = array_map(static fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip, $addresses);
            curl_setopt($curl, CURLOPT_RESOLVE, ["{$host}:{$port}:" . implode(',', $list)]);
        }

        // Second line of defence: looks at the real connection before the request is sent.
        // Missing in libcurl before 7.80.
        if (defined('CURLOPT_PREREQFUNCTION')) {
            $allowed = array_map(inet_pton(...), $addresses);
            curl_setopt(
                $curl,
                CURLOPT_PREREQFUNCTION,
                static fn (CurlHandle $curl, string $ip): int => in_array(@inet_pton($ip), $allowed, true)
                    ? CURL_PREREQFUNC_OK
                    : CURL_PREREQFUNC_ABORT,
            );
        }
    }
}
