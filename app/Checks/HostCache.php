<?php

declare(strict_types=1);

namespace App\Checks;

/**
 * Remembers the checked addresses of a host for one run. PHP can only look up one host at a time,
 * and while it waits, the transfers that are already running stand still.
 */
final class HostCache
{
    /** @var array<string, list<string>|CheckFailure> */
    private array $entries = [];

    public function __construct(private readonly AddressGuard $guard)
    {
    }

    /**
     * @return list<string> see AddressGuard::addresses()
     * @throws CheckFailure
     */
    public function addresses(string $host): array
    {
        $this->load($host);
        $entry = $this->entries[$host];

        return $entry instanceof CheckFailure ? throw $entry : $entry;
    }

    public function load(string $host): void
    {
        if (isset($this->entries[$host])) {
            return;
        }
        try {
            $this->entries[$host] = $this->guard->addresses($host);
        } catch (CheckFailure $failure) {
            $this->entries[$host] = $failure;
        }
    }
}
