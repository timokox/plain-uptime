<?php

declare(strict_types=1);

namespace App\Core;

use App\Repos\LoginAttemptRepo;

/**
 * Limits failed logins. There is deliberately no limit for a user name alone: anybody could use it
 * to lock the administrator out. Refused attempts are not counted, so a lock always ends by itself.
 */
final class LoginThrottle
{
    public const int WINDOW_SECONDS = 900;

    private const int MAX_PER_NAME_AND_NETWORK = 5;
    private const int MAX_PER_NETWORK = 20;
    private const int MAX_PER_DEVICE = 10;
    private const int MAX_SOLVED_PER_NETWORK = 100;
    private const int MAX_CODES = 5;
    private const int MAX_PASSWORD_CHANGES = 10;
    private const int MAX_PER_STATUS_PAGE = 10;
    private const int MAX_RESETS_PER_NETWORK = 5;
    private const int MAX_RESETS_PER_EMAIL = 3;

    public function __construct(private readonly LoginAttemptRepo $attempts, private readonly Signer $signer)
    {
    }

    /**
     * The limits that apply to a login. A browser that has logged in before has its own counter, so
     * strangers cannot lock it out, not even when a proxy makes everybody share one address.
     * The same goes for everybody who has solved a captcha.
     *
     * @return array<string, int> bucket => limit
     */
    public function loginLimits(string $username, string $address, ?string $deviceId, bool $isCaptchaSolved): array
    {
        $network = ClientIp::network($address);
        if ($isCaptchaSolved) {
            return [$this->bucket('solved', $network) => self::MAX_SOLVED_PER_NETWORK];
        }
        if ($deviceId !== null) {
            return [$this->bucket('device', $deviceId) => self::MAX_PER_DEVICE];
        }

        return [
            // The database ignores the case of user names as well.
            $this->bucket('name', $network . "\0" . strtolower($username)) => self::MAX_PER_NAME_AND_NETWORK,
            $this->bucket('network', $network) => self::MAX_PER_NETWORK,
        ];
    }

    /**
     * Codes of the second factor. Counted for each user, because guessing from many networks would
     * otherwise succeed in the end. A known browser has its own counter here as well.
     *
     * @return array<string, int> bucket => limit
     */
    public function codeLimits(int $userId, ?string $deviceId): array
    {
        return [$this->bucket('code', $userId . "\0" . $deviceId) => self::MAX_CODES];
    }

    /** @return array<string, int> bucket => limit */
    public function passwordChangeLimits(int $userId): array
    {
        return [$this->bucket('password', (string) $userId) => self::MAX_PASSWORD_CHANGES];
    }

    /**
     * Passwords for a status page, tried from one network.
     *
     * @return array<string, int> bucket => limit
     */
    public function statusPageLimits(int $pageId, string $address): array
    {
        return [$this->bucket('status', $pageId . "\0" . ClientIp::network($address)) => self::MAX_PER_STATUS_PAGE];
    }

    /**
     * Requests for a link to set a new password. The limit per address keeps mailboxes from being flooded. It
     * locks nobody out, because every request that counts has sent a link to that mailbox.
     *
     * @return array<string, int> bucket => limit
     */
    public function resetLimits(string $email, string $address): array
    {
        return [
            $this->bucket('reset-network', ClientIp::network($address)) => self::MAX_RESETS_PER_NETWORK,
            $this->bucket('reset-email', strtolower($email)) => self::MAX_RESETS_PER_EMAIL,
        ];
    }

    /**
     * Has to be called before the password is checked.
     *
     * @param array<string, int> $limits
     * @return int|null null when the attempt may go ahead, otherwise the time the lock ends
     */
    public function reserve(array $limits, int $now): ?int
    {
        return $this->attempts->reserve($limits, self::WINDOW_SECONDS, $now);
    }

    /**
     * The attempt was successful. The counter of the network only loses this one attempt, otherwise
     * somebody with an account could reset it while guessing the passwords of others.
     *
     * @param array<string, int> $limits
     */
    public function clear(array $limits): void
    {
        foreach (array_keys($limits) as $bucket) {
            str_starts_with($bucket, 'network:') || str_starts_with($bucket, 'solved:')
                ? $this->attempts->deleteLatest($bucket)
                : $this->attempts->deleteAll($bucket);
        }
    }

    /** False when the same value has been used before. It is remembered for the length of the window. */
    public function useOnce(string $value, int $now): bool
    {
        return $this->reserve([$this->bucket('once', $value) => 1], $now) === null;
    }

    private function bucket(string $kind, string $value): string
    {
        return $kind . ':' . $this->signer->sign('login_attempts', $kind . "\0" . $value);
    }
}
