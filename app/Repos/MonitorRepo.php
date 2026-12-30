<?php

declare(strict_types=1);

namespace App\Repos;

use App\Checks\CheckResult;
use App\Core\Db;

/** A monitor is an array of its columns, with settings as an array instead of JSON. */
final class MonitorRepo
{
    public const string TYPE_HTTP = 'http';

    public const string STATE_PENDING = 'pending';
    public const string STATE_PAUSED = 'paused';

    private const string COLUMNS = 'id, name, type, target, settings, interval_seconds, timeout_seconds,
        confirm_failures, state, last_checked_at, next_check_at, created_at';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_map(
            self::decode(...),
            $this->db->all('SELECT ' . self::COLUMNS . ' FROM monitors ORDER BY name COLLATE NOCASE, id'),
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->one('SELECT ' . self::COLUMNS . ' FROM monitors WHERE id = :id', ['id' => $id]);

        return $row === null ? null : self::decode($row);
    }

    /**
     * @param array{name: string, target: string, settings: array<string, mixed>, interval_seconds: int,
     *        timeout_seconds: int, confirm_failures: int} $values
     * @return int ID of the new monitor
     */
    public function create(string $type, array $values, int $nextCheckAt, int $now): int
    {
        return $this->db->insert('monitors', [
            ...self::encode($values),
            'type' => $type,
            'state' => self::STATE_PENDING,
            'next_check_at' => $nextCheckAt,
            'created_at' => $now,
        ]);
    }

    /**
     * A shorter interval applies at once, instead of after the check that was planned with the old one.
     *
     * @param array<string, mixed> $values see create()
     */
    public function update(int $id, array $values, int $now): void
    {
        $this->db->run(
            'UPDATE monitors SET name = :name, target = :target, settings = :settings,
                interval_seconds = :interval_seconds, timeout_seconds = :timeout_seconds,
                confirm_failures = :confirm_failures, next_check_at = MIN(next_check_at, :latest_check_at)
            WHERE id = :id',
            [...self::encode($values), 'latest_check_at' => $now + $values['interval_seconds'], 'id' => $id],
        );
    }

    public function pause(int $id, int $now): void
    {
        $this->db->run(
            'UPDATE monitors SET state = :paused, state_changed_at = :now WHERE id = :id AND state <> :paused_before',
            ['paused' => self::STATE_PAUSED, 'paused_before' => self::STATE_PAUSED, 'now' => $now, 'id' => $id],
        );
    }

    /** Starts over: the last known state may be long out of date. */
    public function resume(int $id, int $now): void
    {
        $this->db->run(
            'UPDATE monitors SET state = :pending, state_changed_at = :changed_at, next_check_at = :next_check_at,
                consecutive_failures = 0, first_failed_at = NULL
            WHERE id = :id AND state = :paused',
            [
                'pending' => self::STATE_PENDING,
                'paused' => self::STATE_PAUSED,
                'changed_at' => $now,
                'next_check_at' => $now,
                'id' => $id,
            ],
        );
    }

    /**
     * Monitors to check, the longest overdue first.
     *
     * @return list<array<string, mixed>>
     */
    public function due(int $until, int $limit): array
    {
        return array_map(self::decode(...), $this->db->all(
            'SELECT ' . self::COLUMNS . ' FROM monitors
            WHERE next_check_at <= :until AND state <> :paused ORDER BY next_check_at, id LIMIT :limit',
            ['until' => $until, 'paused' => self::STATE_PAUSED, 'limit' => $limit],
        ));
    }

    /** @return int|null in seconds, of the monitors that are not paused; null when there are none */
    public function shortestInterval(): ?int
    {
        return $this->db->value(
            'SELECT MIN(interval_seconds) FROM monitors WHERE state <> :paused',
            ['paused' => self::STATE_PAUSED],
        );
    }

    /** @return bool false when the monitor was deleted or paused during the check, whose result is then dropped */
    public function saveResult(int $id, CheckResult $result, int $checkedAt, int $nextCheckAt): bool
    {
        return $this->db->transaction(function () use ($id, $result, $checkedAt, $nextCheckAt): bool {
            $isActive = $this->db->run(
                'UPDATE monitors SET last_checked_at = :checked_at, next_check_at = :next_check_at
                WHERE id = :id AND state <> :paused',
                [
                    'checked_at' => $checkedAt,
                    'next_check_at' => $nextCheckAt,
                    'id' => $id,
                    'paused' => self::STATE_PAUSED,
                ],
            ) > 0;
            if ($isActive) {
                $this->db->insert('checks', [
                    'monitor_id' => $id,
                    'checked_at' => $checkedAt,
                    'is_ok' => (int) $result->isOk,
                    'response_ms' => $result->responseMs,
                    'connect_ms' => $result->connectMs,
                    'tls_ms' => $result->tlsMs,
                    'status_code' => $result->statusCode,
                    'error' => $result->error,
                    'detail' => $result->detail,
                ]);
            }

            return $isActive;
        });
    }

    /** @return list<array<string, mixed>> newest first */
    public function latestResults(int $id, int $limit): array
    {
        return $this->db->all(
            'SELECT checked_at, is_ok, response_ms, status_code, error FROM checks
            WHERE monitor_id = :id ORDER BY checked_at DESC, id DESC LIMIT :limit',
            ['id' => $id, 'limit' => $limit],
        );
    }

    /** @return array<int, bool> monitor ID => whether its latest check succeeded; without those never checked */
    public function latestOutcomes(): array
    {
        $rows = $this->db->all(
            'SELECT id, (SELECT is_ok FROM checks WHERE monitor_id = monitors.id
                ORDER BY checked_at DESC, checks.id DESC LIMIT 1) AS is_ok FROM monitors',
        );

        return array_map(boolval(...), array_filter(
            array_column($rows, 'is_ok', 'id'),
            static fn (?int $isOk): bool => $isOk !== null,
        ));
    }

    /** Results and incidents go with it. */
    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM monitors WHERE id = :id', ['id' => $id]);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, scalar>
     */
    private static function encode(array $values): array
    {
        return [...$values, 'settings' => json_encode($values['settings'], JSON_THROW_ON_ERROR)];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decode(array $row): array
    {
        return [...$row, 'settings' => json_decode($row['settings'], true, flags: JSON_THROW_ON_ERROR)];
    }
}
