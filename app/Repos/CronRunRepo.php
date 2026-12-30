<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

final class CronRunRepo
{
    public const string SOURCE_CLI = 'cli';
    public const string SOURCE_WEB = 'web';

    private const int KEPT_RUNS = 1000;

    public function __construct(private readonly Db $db)
    {
    }

    /** Records the start, so that aborted runs can be seen as well, and forgets old runs. */
    public function start(string $source, int $now): int
    {
        $id = $this->db->insert('cron_runs', ['started_at' => $now, 'source' => $source]);
        $this->db->run('DELETE FROM cron_runs WHERE id <= :id', ['id' => $id - self::KEPT_RUNS]);

        return $id;
    }

    public function finish(int $id, int $durationMs, int $checked, int $remaining): void
    {
        $this->db->run(
            'UPDATE cron_runs SET duration_ms = :duration_ms, checked = :checked, remaining = :remaining WHERE id = :id',
            ['duration_ms' => $durationMs, 'checked' => $checked, 'remaining' => $remaining, 'id' => $id],
        );
    }

    /** @return list<array<string, mixed>> newest first */
    public function latest(int $limit): array
    {
        return $this->db->all(
            'SELECT started_at, source, duration_ms, checked, remaining FROM cron_runs ORDER BY id DESC LIMIT :limit',
            ['limit' => $limit],
        );
    }
}
