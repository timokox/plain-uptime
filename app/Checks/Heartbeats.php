<?php

declare(strict_types=1);

namespace App\Checks;

use App\Repos\MonitorRepo;
use SensitiveParameter;

/** Monitors that wait for calls to an address with a secret token. */
final readonly class Heartbeats
{
    private const int TOKEN_BYTES = 16;

    public function __construct(private MonitorRepo $monitors, private MonitorLifecycle $lifecycle)
    {
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(self::TOKEN_BYTES));
    }

    /** @return bool false when no monitor has this token */
    public function ping(#[SensitiveParameter] string $token, int $now): bool
    {
        $isToken = preg_match('/\A[0-9a-f]{' . self::TOKEN_BYTES * 2 . '}\z/', $token) === 1;
        $id = $isToken ? $this->monitors->idByToken($token) : null;

        return $id !== null && $this->lifecycle->recordPing($id, $now);
    }

    /** For the cron job, after the checks. */
    public function findMissing(int $now): void
    {
        foreach ($this->monitors->withoutPing($now) as $id) {
            $this->lifecycle->recordMissingPing($id, $now);
        }
    }
}
