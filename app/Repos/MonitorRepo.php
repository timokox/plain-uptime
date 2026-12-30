<?php

declare(strict_types=1);

namespace App\Repos;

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
