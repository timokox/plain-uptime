<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/** Requests for a link to set a new password, and the tokens made from them. */
final class PasswordResetRepo
{
    private const string WAITING = 'sent_at IS NULL AND attempts < :max_attempts';

    public function __construct(private readonly Db $db)
    {
    }

    /** One request per address is enough. Does the same work whether a user has the address or not. */
    public function request(string $email, int $maxAttempts, int $now): void
    {
        $this->db->transaction(function () use ($email, $maxAttempts, $now): void {
            $waiting = $this->db->value(
                'SELECT 1 FROM password_resets WHERE email = :email AND ' . self::WAITING,
                ['email' => $email, 'max_attempts' => $maxAttempts],
            );
            if ($waiting === null) {
                $this->db->insert('password_resets', ['email' => $email, 'created_at' => $now]);
            }
        });
    }

    /** Removes what has expired and requests for addresses that no user has. */
    public function clean(int $lifetimeSeconds, int $now): void
    {
        $this->db->run(
            'DELETE FROM password_resets WHERE COALESCE(expires_at, created_at + :lifetime) <= :now
                OR (token_hash IS NULL AND email NOT IN (SELECT email FROM users))',
            ['lifetime' => $lifetimeSeconds, 'now' => $now],
        );
    }

    /**
     * @param int $afterId only younger ones, so that a run tries each only once
     * @return array<string, mixed>|null the oldest request without an e-mail
     */
    public function nextWaiting(int $maxAttempts, int $afterId = 0): ?array
    {
        return $this->db->one(
            'SELECT id, email FROM password_resets WHERE id > :after_id AND ' . self::WAITING . ' ORDER BY id LIMIT 1',
            ['after_id' => $afterId, 'max_attempts' => $maxAttempts],
        );
    }

    /** Replaces the token of an earlier attempt. Counted before sending, like messages in the outbox. */
    public function saveToken(int $id, int $userId, string $tokenHash, string $passwordProof, int $expiresAt): void
    {
        $this->db->run(
            'UPDATE password_resets SET attempts = attempts + 1, user_id = :user_id, token_hash = :token_hash,
                password_proof = :password_proof, expires_at = :expires_at
            WHERE id = :id',
            [
                'user_id' => $userId,
                'token_hash' => $tokenHash,
                'password_proof' => $passwordProof,
                'expires_at' => $expiresAt,
                'id' => $id,
            ],
        );
    }

    public function markSent(int $id, int $now): void
    {
        $this->db->run('UPDATE password_resets SET sent_at = :now WHERE id = :id', ['now' => $now, 'id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findByToken(string $tokenHash, int $now): ?array
    {
        return $this->db->one(
            'SELECT id, user_id, password_proof FROM password_resets WHERE token_hash = :token_hash AND expires_at > :now',
            ['token_hash' => $tokenHash, 'now' => $now],
        );
    }

    /** @return bool false when another request was faster */
    public function delete(int $id): bool
    {
        return $this->db->run('DELETE FROM password_resets WHERE id = :id', ['id' => $id]) > 0;
    }
}
