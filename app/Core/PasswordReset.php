<?php

declare(strict_types=1);

namespace App\Core;

use App\Repos\PasswordResetRepo;
use App\Repos\UserRepo;
use SensitiveParameter;

/**
 * Sets a new password with a link from an e-mail. The website only notes the address. The cron job looks for
 * the user, creates the token and sends it, so the answer to a visitor cannot tell whether the address exists.
 */
final readonly class PasswordReset
{
    public const int LIFETIME_SECONDS = 3600;
    public const int MAX_ATTEMPTS = 5;

    public function __construct(private PasswordResetRepo $resets, private UserRepo $users, private Signer $signer)
    {
    }

    public function request(string $email, int $now): void
    {
        $this->resets->request($email, self::MAX_ATTEMPTS, $now);
    }

    /** For the cron job: whether somebody waits for an e-mail. */
    public function isWaiting(int $now): bool
    {
        $this->resets->clean(self::LIFETIME_SECONDS, $now);

        return $this->resets->nextWaiting(self::MAX_ATTEMPTS) !== null;
    }

    /**
     * Creates the token for the next request. Only the return value contains it, the database has a hash.
     *
     * @return array{id: int, user: array<string, mixed>, token: string}|null
     */
    public function next(int $now, int $afterId = 0): ?array
    {
        $this->resets->clean(self::LIFETIME_SECONDS, $now);
        $request = $this->resets->nextWaiting(self::MAX_ATTEMPTS, $afterId);
        $user = $request === null ? null : $this->users->findByEmail($request['email']);
        if ($user === null) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $this->resets->saveToken(
            $request['id'],
            $user['id'],
            self::hash($token),
            $this->proof($user),
            $now + self::LIFETIME_SECONDS,
        );

        return ['id' => $request['id'], 'user' => $user, 'token' => $token];
    }

    public function markSent(int $id, int $now): void
    {
        $this->resets->markSent($id, $now);
    }

    /** @return array<string, mixed>|null the user who may set a new password; does not use up the token */
    public function user(#[SensitiveParameter] string $token, int $now): ?array
    {
        return $this->find($token, $now)['user'] ?? null;
    }

    /**
     * Uses up the token.
     *
     * @return array<string, mixed>|null see user()
     */
    public function redeem(#[SensitiveParameter] string $token, int $now): ?array
    {
        $found = $this->find($token, $now);

        return $found !== null && $this->resets->delete($found['id']) ? $found['user'] : null;
    }

    /** @return array{id: int, user: array<string, mixed>}|null */
    private function find(#[SensitiveParameter] string $token, int $now): ?array
    {
        $reset = $this->resets->findByToken(self::hash($token), $now);
        $user = $reset === null ? null : $this->users->find($reset['user_id']);

        return $user !== null && hash_equals($this->proof($user), $reset['password_proof'])
            ? ['id' => $reset['id'], 'user' => $user]
            : null;
    }

    /**
     * Changes with the password and the address, which ends all links that were sent before.
     *
     * @param array<string, mixed> $user
     */
    private function proof(array $user): string
    {
        return $this->signer->sign('password_reset', $user['id'] . "\0" . $user['password_hash'] . "\0" . $user['email']);
    }

    /** Without a key or salt, because a random token of this length cannot be guessed. */
    private static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
