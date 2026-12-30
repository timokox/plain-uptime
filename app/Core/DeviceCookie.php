<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Marks a browser that has logged in before. It grants no access, but a counter of its own for
 * failed logins, see LoginThrottle. A new password makes it invalid.
 */
final class DeviceCookie
{
    public const string NAME = 'app_device';

    private const int LIFETIME_SECONDS = 180 * 86400;

    public function __construct(
        private readonly Signer $signer,
        private readonly string $basePath,
        private readonly bool $isHttps,
    ) {}

    /** @param array<string, mixed> $user */
    public function send(array $user, int $now): void
    {
        setcookie(self::NAME, $this->create($user, $now), [
            'expires' => $now + self::LIFETIME_SECONDS,
            'path' => $this->basePath === '' ? '/' : encodePath($this->basePath),
            'secure' => $this->isHttps,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    /** @param array<string, mixed> $user */
    public function create(array $user, int $now): string
    {
        $data = bin2hex(random_bytes(16)) . '.' . ($now + self::LIFETIME_SECONDS);

        return $data . '.' . $this->sign($data, $user);
    }

    /**
     * @param array<string, mixed>|null $user the user who is trying to log in
     * @return string|null ID of the browser, null when it is not known for this user
     */
    public function id(mixed $cookie, ?array $user, int $now): ?string
    {
        if (
            $user === null
            || !is_string($cookie)
            || preg_match('/\A(([0-9a-f]{32})\.([0-9]{1,12}))\.([0-9a-f]{64})\z/', $cookie, $matches) !== 1
            || !hash_equals($this->sign($matches[1], $user), $matches[4])
            || (int) $matches[3] <= $now
        ) {
            return null;
        }

        return $matches[2];
    }

    /** @param array<string, mixed> $user */
    private function sign(string $data, array $user): string
    {
        return $this->signer->sign('device', $data . "\0" . $user['id'] . "\0" . $user['password_hash']);
    }
}
