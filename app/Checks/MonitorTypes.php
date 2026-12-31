<?php

declare(strict_types=1);

namespace App\Checks;

use OutOfBoundsException;

/** All types of monitors. */
final readonly class MonitorTypes
{
    public const string DEFAULT = 'http';

    /** @param array<string, MonitorType> $types name => type */
    public function __construct(private array $types)
    {
    }

    public static function create(AddressGuard $guard, CredentialStore $credentials, string $userAgent): self
    {
        $http = new HttpType($guard, $credentials, $userAgent);
        $tcp = new TcpType($guard);

        return new self([
            'http' => $http,
            'keyword' => new KeywordType($http),
            'tls' => new TlsType($tcp),
            'tcp' => $tcp,
            'dns' => new DnsType(),
            'heartbeat' => new HeartbeatType(),
        ]);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->types);
    }

    public function has(string $name): bool
    {
        return isset($this->types[$name]);
    }

    public function get(string $name): MonitorType
    {
        return $this->types[$name] ?? throw new OutOfBoundsException("Unknown type of monitor: {$name}");
    }
}
