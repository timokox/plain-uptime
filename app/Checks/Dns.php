<?php

declare(strict_types=1);

namespace App\Checks;

/** Asks the name server of the host. */
final class Dns
{
    /** Some hosts disable the function. */
    public static function isAvailable(): bool
    {
        return function_exists('dns_get_record');
    }

    /**
     * @param int $type one of the DNS_ constants
     * @return list<array<string, mixed>>|null see dns_get_record(); null when the name server has failed
     */
    public static function records(string $host, int $type): ?array
    {
        // A name server that does not answer would block for 10 seconds or more. glibc reads this setting
        // with every query; other systems ignore it.
        if (function_exists('putenv') && getenv('RES_OPTIONS') === false) {
            putenv('RES_OPTIONS=timeout:2 attempts:1');
        }

        // The final dot keeps the search domain of the server out of it.
        $records = @dns_get_record($host . '.', $type);

        return $records === false ? null : $records;
    }
}
