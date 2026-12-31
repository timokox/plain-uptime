<?php

declare(strict_types=1);

namespace App\Core;

use App\Repos\UserRepo;
use SensitiveParameter;

/** Who is logged in. */
final class Auth
{
    /** Even a session in constant use ends after this time. */
    private const int MAX_SECONDS = 7 * 86400;
    private const string KEY = 'auth';
    private const string WAITING_KEY = 'waiting_for_code';
    private const int WAITING_SECONDS = 600;

    public function __construct(
        private readonly Session $session,
        private readonly UserRepo $users,
        private readonly Signer $signer,
    ) {}

    /** @return array<string, mixed>|null the logged-in user */
    public function user(int $now): ?array
    {
        $state = $this->session->exists() ? $this->session->get(self::KEY) : null;
        if (!is_array($state)) {
            return null;
        }

        $user = $this->users->find($state['user_id']);
        if (
            $user === null
            || $now - $state['seen_at'] >= Session::IDLE_SECONDS
            || $now - $state['started_at'] >= self::MAX_SECONDS
            || !hash_equals($this->proof($user), $state['proof'])
        ) {
            $this->session->restart();
            return null;
        }
        $this->session->set(self::KEY, ['seen_at' => $now] + $state);

        return $user;
    }

    /**
     * Takes equally long whether the user exists or not.
     *
     * @param array<string, mixed>|null $user
     */
    public function isPasswordCorrect(?array $user, #[SensitiveParameter] string $password): bool
    {
        // For unknown names, any existing hash serves as a stand-in with exactly the same cost.
        $isCorrect = password_verify($password, $user['password_hash'] ?? $this->users->anyPasswordHash());

        return $isCorrect && $user !== null;
    }

    /** @param array<string, mixed> $user */
    public function logIn(array $user, int $now): void
    {
        $this->session->restart();
        $this->session->set(self::KEY, [
            'user_id' => $user['id'],
            'proof' => $this->proof($user),
            'started_at' => $now,
            'seen_at' => $now,
        ]);
    }

    /**
     * Remembers that the password was correct while the second factor is still missing.
     *
     * @param array<string, mixed> $user
     */
    public function waitForCode(array $user, int $now): void
    {
        $this->session->restart();
        $this->session->set(self::WAITING_KEY, [
            'user_id' => $user['id'],
            'proof' => $this->proof($user),
            'expires_at' => $now + self::WAITING_SECONDS,
        ]);
    }

    /** @return array<string, mixed>|null the user who still has to enter a code */
    public function userWaitingForCode(int $now): ?array
    {
        $state = $this->session->exists() ? $this->session->get(self::WAITING_KEY) : null;
        $user = is_array($state) && $now < $state['expires_at'] ? $this->users->find($state['user_id']) : null;

        return $user !== null && hash_equals($this->proof($user), $state['proof']) ? $user : null;
    }

    public function logOut(): void
    {
        $this->session->restart();
    }

    /**
     * Saves a new password. All sessions and known browsers of the user end with it.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed> the changed user
     */
    public function changePassword(array $user, #[SensitiveParameter] string $password): array
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $this->users->setPasswordHash($user['id'], $hash);

        return [...$user, 'password_hash' => $hash];
    }

    /**
     * Changes with the password, which ends all other sessions without having to know them.
     *
     * @param array<string, mixed> $user
     */
    private function proof(array $user): string
    {
        return $this->signer->sign('session', $user['id'] . "\0" . $user['password_hash']);
    }
}
