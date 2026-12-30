<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\IpNetwork;
use Closure;

/**
 * Keeps checks away from the internal network of the host (SSRF). The caller has to connect to exactly
 * the addresses returned here: a second DNS query could give a different answer.
 */
final readonly class AddressGuard
{
    /** Private, local and reserved networks. */
    private const array BLOCKED_IPV4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3',
    ];
    /** Everything public is in here, apart from the exceptions below. */
    private const string PUBLIC_IPV6 = '2000::/3';
    /** Protocol assignments with Teredo, documentation and 6to4, which can contain private IPv4 addresses. */
    private const array BLOCKED_IPV6 = ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20'];
    /** IPv6-only networks reach IPv4 servers through these addresses. The last four bytes are the IPv4 address. */
    private const string NAT64 = '64:ff9b::/96';

    /** @param (Closure(string): list<string>)|null $resolve host name => addresses, replaced in tests */
    public function __construct(public bool $isPrivateAllowed, private ?Closure $resolve = null)
    {
    }

    /**
     * @param string $host host name or IP address, IPv6 without brackets
     * @return list<string> the only addresses to connect to; empty when every address is allowed
     * @throws CheckFailure "dns" or "blocked_address"
     */
    public function addresses(string $host): array
    {
        if ($this->isPrivateAllowed) {
            return [];
        }

        $isAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $addresses = $isAddress ? [$host] : ($this->resolve ?? self::resolve(...))($host);
        if ($addresses === []) {
            throw new CheckFailure('dns');
        }
        // One bad address is enough. A public site has no reason to name an internal one.
        if (!array_all($addresses, self::isPublic(...))) {
            throw new CheckFailure('blocked_address');
        }

        return $addresses;
    }

    public static function isPublic(string $address): bool
    {
        // Also turns IPv4 written as IPv6 ("::ffff:127.0.0.1") into plain IPv4.
        $bytes = IpNetwork::bytes($address);
        if ($bytes === null) {
            return false;
        }
        if (strlen($bytes) === 4) {
            return !IpNetwork::isInAny($address, self::BLOCKED_IPV4);
        }
        if (IpNetwork::isInAny($address, [self::NAT64])) {
            return self::isPublic((string) inet_ntop(substr($bytes, 12)));
        }

        return IpNetwork::isInAny($address, [self::PUBLIC_IPV6])
            && !IpNetwork::isInAny($address, self::BLOCKED_IPV6);
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        // Some hosts disable the function.
        if (!function_exists('dns_get_record')) {
            return gethostbynamel($host) ?: [];
        }

        // A name server that does not answer would block for 10 seconds or more. glibc reads this setting
        // with every query; other systems ignore it.
        if (function_exists('putenv') && getenv('RES_OPTIONS') === false) {
            putenv('RES_OPTIONS=timeout:2 attempts:1');
        }

        // The final dot keeps the search domain of the server out of it.
        $ipv4 = @dns_get_record($host . '.', DNS_A);
        if ($ipv4 === false) {
            // The name server has failed, so do not wait for it a second time.
            return [];
        }

        return [
            ...array_column($ipv4, 'ip'),
            ...array_column(@dns_get_record($host . '.', DNS_AAAA) ?: [], 'ipv6'),
        ];
    }
}
