<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;

/** Turns a stored monitor into a check. */
final readonly class HttpCheckFactory
{
    public function __construct(private CredentialStore $credentials, private string $userAgent)
    {
    }

    /**
     * @param array<string, mixed> $monitor see MonitorRepo
     * @param Closure(string): list<string> $addresses see AddressGuard::addresses()
     * @throws CheckFailure "credentials_unreadable", because a check without them would show a wrong result
     */
    public function create(array $monitor, Closure $addresses, int $maxSeconds): HttpCheck
    {
        $credentials = $this->credentials->read($monitor) ?? throw new CheckFailure('credentials_unreadable');
        $settings = new HttpSettings(
            TargetUrl::parse($monitor['target']),
            $monitor['settings']['method'],
            $monitor['timeout_seconds'],
            $monitor['settings']['expected_statuses'],
            $monitor['settings']['is_following_redirects'],
            $credentials,
        );

        return new HttpCheck($settings, $addresses, $this->userAgent, $maxSeconds);
    }
}
