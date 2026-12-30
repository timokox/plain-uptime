<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\Lock;
use App\Core\Session;

/**
 * The button "Check now". The result is shown once and not stored with the other results, because
 * checks at arbitrary times would distort the uptime.
 */
final readonly class ManualCheck
{
    private const string SESSION_KEY = 'manual_check';

    public function __construct(
        private Session $session,
        private Lock $lock,
        private CredentialStore $credentials,
        private AddressGuard $guard,
        private string $userAgent,
        private int $maxSeconds,
    ) {}

    /** @param array<string, mixed> $monitor */
    public function run(array $monitor): void
    {
        // PHP locks the session file. Without this, all other pages of the user would wait for the check.
        $this->session->close();

        // One at a time, so that repeated clicks cannot use up all PHP processes of the host.
        if ($this->lock->acquire()) {
            try {
                $result = $this->check($monitor);
            } finally {
                $this->lock->release();
            }
        } else {
            $result = new CheckResult(false, error: 'busy');
        }

        $this->session->set(self::SESSION_KEY, ['monitor_id' => $monitor['id'], ...get_object_vars($result)]);
    }

    /** The result of the last run for this monitor, only once. */
    public function takeResult(int $monitorId): ?CheckResult
    {
        $values = $this->session->get(self::SESSION_KEY);
        if (!is_array($values)) {
            return null;
        }
        $this->session->set(self::SESSION_KEY, null);
        $isWanted = $values['monitor_id'] === $monitorId;
        unset($values['monitor_id']);

        return $isWanted ? new CheckResult(...$values) : null;
    }

    /** @param array<string, mixed> $monitor */
    private function check(array $monitor): CheckResult
    {
        $credentials = $this->credentials->read($monitor);
        if ($credentials === null) {
            return new CheckResult(false, error: 'credentials_unreadable');
        }

        $settings = new HttpSettings(
            TargetUrl::parse($monitor['target']),
            $monitor['settings']['method'],
            $monitor['timeout_seconds'],
            $monitor['settings']['expected_statuses'],
            $monitor['settings']['is_following_redirects'],
            $credentials,
        );

        return (new HttpCheck($settings, $this->guard->addresses(...), $this->userAgent, $this->maxSeconds))->run();
    }
}
