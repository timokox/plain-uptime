<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/** Second factors of the users and their recovery codes. */
final class TwoFactorRepo
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, mixed>|null null when the user has none */
    public function find(int $userId): ?array
    {
        // The update page needs a login, so the table may still be missing. Nobody has a second factor then.
        $hasTable = $this->db->value("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'two_factor'") !== null;

        return $hasTable
            ? $this->db->one('SELECT secret_enc, last_step, enabled_at FROM two_factor WHERE user_id = :id', ['id' => $userId])
            : null;
    }

    /** @param list<string> $codeHashes */
    public function create(int $userId, string $encryptedSecret, int $lastStep, array $codeHashes, int $now): void
    {
        $this->db->transaction(function () use ($userId, $encryptedSecret, $lastStep, $codeHashes, $now): void {
            $this->db->insert('two_factor', [
                'user_id' => $userId,
                'secret_enc' => $encryptedSecret,
                'last_step' => $lastStep,
                'enabled_at' => $now,
            ]);
            $this->insertCodes($userId, $codeHashes);
        });
    }

    public function delete(int $userId): void
    {
        $this->db->run('DELETE FROM two_factor WHERE user_id = :id', ['id' => $userId]);
    }

    /** @return bool false when this or a later code has been used already */
    public function useStep(int $userId, int $step): bool
    {
        return $this->db->run(
            'UPDATE two_factor SET last_step = :step WHERE user_id = :id AND last_step < :limit',
            ['step' => $step, 'limit' => $step, 'id' => $userId],
        ) > 0;
    }

    /** @return bool false when there is no such code */
    public function useCode(int $userId, string $codeHash): bool
    {
        return $this->db->run(
            'DELETE FROM recovery_codes WHERE user_id = :id AND code_hash = :hash',
            ['id' => $userId, 'hash' => $codeHash],
        ) > 0;
    }

    public function countCodes(int $userId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM recovery_codes WHERE user_id = :id', ['id' => $userId]);
    }

    /** @param list<string> $codeHashes */
    public function replaceCodes(int $userId, array $codeHashes): void
    {
        $this->db->transaction(function () use ($userId, $codeHashes): void {
            $this->db->run('DELETE FROM recovery_codes WHERE user_id = :id', ['id' => $userId]);
            $this->insertCodes($userId, $codeHashes);
        });
    }

    /** @param list<string> $codeHashes */
    private function insertCodes(int $userId, array $codeHashes): void
    {
        foreach ($codeHashes as $hash) {
            $this->db->insert('recovery_codes', ['user_id' => $userId, 'code_hash' => $hash]);
        }
    }
}
