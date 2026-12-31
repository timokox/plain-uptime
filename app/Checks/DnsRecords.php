<?php

declare(strict_types=1);

namespace App\Checks;

/** Brings DNS records into one form, so that expected and real ones can be compared. */
final class DnsRecords
{
    public const array TYPES = [
        'A' => DNS_A, 'AAAA' => DNS_AAAA, 'CNAME' => DNS_CNAME, 'MX' => DNS_MX, 'NS' => DNS_NS, 'TXT' => DNS_TXT,
    ];

    /**
     * @param array<string, mixed> $record see dns_get_record()
     * @return string|null null for a record of another type, such as the CNAME on the way to an address
     */
    public static function value(array $record, string $type): ?string
    {
        if (($record['type'] ?? null) !== $type) {
            return null;
        }

        return match ($type) {
            'A' => $record['ip'],
            'AAAA' => self::normalise($record['ipv6'], $type),
            // A single dot means that the domain takes no mail.
            'MX' => $record['pri'] . ' ' . (self::name($record['target']) ?: '.'),
            'CNAME', 'NS' => self::name($record['target']),
            'TXT' => $record['txt'],
        };
    }

    /** @return string|null an expected value in the same form as value(), null when it is not possible */
    public static function normalise(string $value, string $type): ?string
    {
        $isMail = preg_match('/\A(?:([0-9]{1,5})\s+)?(\S+)\z/', $value, $mail) === 1;

        return match ($type) {
            'A' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false ? null : $value,
            'AAAA' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false
                ? null : (string) inet_ntop((string) inet_pton($value)),
            'CNAME', 'NS' => self::isName($value) ? self::name($value) : null,
            'MX' => $isMail && self::isName($mail[2])
                ? ($mail[1] === '' ? '' : (int) $mail[1] . ' ') . self::name($mail[2]) : null,
            'TXT' => $value,
            default => null,
        };
    }

    /**
     * @param list<string> $expected see normalise()
     * @param list<string> $found see value()
     * @return bool whether all expected ones are there. Others may exist as well.
     */
    public static function containsAll(array $expected, array $found, string $type): bool
    {
        // The priority of a mail server may be left out.
        $known = $type === 'MX'
            ? [...$found, ...array_map(static fn (string $value): string => explode(' ', $value, 2)[1], $found)]
            : $found;

        return array_diff($expected, $known) === [];
    }

    private static function name(string $name): string
    {
        return strtolower(rtrim($name, '.'));
    }

    private static function isName(string $value): bool
    {
        try {
            return filter_var(TargetUrl::parseHost($value), FILTER_VALIDATE_IP) === false;
        } catch (CheckFailure) {
            return false;
        }
    }
}
