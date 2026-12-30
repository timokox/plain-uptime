<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

final class LoginAttemptRepo
{
    public function __construct(private readonly Db $db)
    {
    }

    /**
     * Records one attempt in every bucket, or in none if one of them is full. Checking and recording
     * share a transaction, so parallel requests cannot slip through together.
     *
     * @param array<string, int> $limits bucket => attempts allowed within the window
     * @return int|null null when recorded, otherwise the time from which the next attempt is possible
     */
    public function reserve(array $limits, int $windowSeconds, int $now): ?int
    {
        return $this->db->transaction(function () use ($limits, $windowSeconds, $now): ?int {
            $this->db->run('DELETE FROM login_attempts WHERE attempted_at <= :limit', ['limit' => $now - $windowSeconds]);

            $retryAt = $this->retryAt($limits, $windowSeconds);
            if ($retryAt === null) {
                foreach (array_keys($limits) as $bucket) {
                    $this->db->insert('login_attempts', ['bucket' => $bucket, 'attempted_at' => $now]);
                }
            }

            return $retryAt;
        });
    }

    public function deleteAll(string $bucket): void
    {
        $this->db->run('DELETE FROM login_attempts WHERE bucket = :bucket', ['bucket' => $bucket]);
    }

    public function deleteLatest(string $bucket): void
    {
        $this->db->run(
            'DELETE FROM login_attempts WHERE id = (SELECT MAX(id) FROM login_attempts WHERE bucket = :bucket)',
            ['bucket' => $bucket],
        );
    }

    /** @param array<string, int> $limits */
    private function retryAt(array $limits, int $windowSeconds): ?int
    {
        $retryAt = null;
        foreach ($limits as $bucket => $limit) {
            // The bucket has room again as soon as this attempt has left the window.
            $blocking = $this->db->value(
                'SELECT attempted_at FROM login_attempts WHERE bucket = :bucket
                 ORDER BY attempted_at DESC LIMIT 1 OFFSET :offset',
                ['bucket' => $bucket, 'offset' => $limit - 1],
            );
            if ($blocking !== null) {
                $retryAt = max($retryAt ?? 0, $blocking + $windowSeconds);
            }
        }

        return $retryAt;
    }
}
