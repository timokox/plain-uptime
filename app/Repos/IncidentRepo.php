<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

final class IncidentRepo
{
    public const string END_RECOVERED = 'recovered';
    public const string END_PAUSED = 'paused';
    public const string END_CHANGED = 'changed';

    private const string DURATION = 'MAX(0, COALESCE(ended_at, :now) - started_at) AS duration_seconds';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return int ID of the new incident */
    public function open(int $monitorId, int $startedAt, string $cause, ?string $detail): int
    {
        return $this->db->insert('incidents', [
            'monitor_id' => $monitorId,
            'started_at' => $startedAt,
            'cause' => $cause,
            'detail' => $detail,
        ]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one(
            'SELECT id, monitor_id, started_at, ended_at, end_reason, cause, detail FROM incidents WHERE id = :id',
            ['id' => $id],
        );
    }

    /** @return int|null ID of the incident, null when none was open */
    public function endOpen(int $monitorId, int $now, string $reason): ?int
    {
        $id = $this->db->value(
            'SELECT id FROM incidents WHERE monitor_id = :monitor_id AND ended_at IS NULL',
            ['monitor_id' => $monitorId],
        );
        if ($id !== null) {
            // The clock of the server may have been set back.
            $this->db->run(
                'UPDATE incidents SET ended_at = MAX(started_at, :now), end_reason = :reason WHERE id = :id',
                ['now' => $now, 'reason' => $reason, 'id' => $id],
            );
        }

        return $id;
    }

    /** @return list<array{id: int, monitor_id: int, started_at: int, reminder_seconds: int}> outages that last long enough for a reminder */
    public function withReminder(int $now): array
    {
        return $this->db->all(
            'SELECT incidents.id, monitor_id, started_at, reminder_seconds
            FROM incidents JOIN monitors ON monitors.id = monitor_id
            WHERE ended_at IS NULL AND reminder_seconds > 0 AND started_at + reminder_seconds <= :now ORDER BY incidents.id',
            ['now' => $now],
        );
    }

    /** @return list<array<string, mixed>> open ones, the longest first, see latest() */
    public function ongoing(int $now): array
    {
        return $this->db->all(
            'SELECT incidents.id, monitor_id, name AS monitor_name, started_at, cause, detail, ' . self::DURATION . '
            FROM incidents JOIN monitors ON monitors.id = monitor_id WHERE ended_at IS NULL ORDER BY started_at, incidents.id',
            ['now' => $now],
        );
    }

    /** @return list<array{started_at: int, ended_at: int}> parts of outages since $from, cut to the period */
    public function during(int $monitorId, int $from, int $now): array
    {
        return $this->db->all(
            'SELECT MAX(started_at, :from) AS started_at, COALESCE(ended_at, :now) AS ended_at FROM incidents
            WHERE monitor_id = :monitor_id AND COALESCE(ended_at, :open_until) > :ended_after ORDER BY started_at',
            ['from' => $from, 'now' => $now, 'monitor_id' => $monitorId, 'open_until' => $now, 'ended_after' => $from],
        );
    }

    /** @return list<array<string, mixed>> newest first, with the name of the monitor; an open one lasts until $now */
    public function latest(int $now, int $limit, int $offset = 0): array
    {
        return $this->db->all(
            'SELECT incidents.id, monitor_id, name AS monitor_name, started_at, ended_at, end_reason, cause, detail,
                ' . self::DURATION . '
            FROM incidents JOIN monitors ON monitors.id = monitor_id
            ORDER BY started_at DESC, incidents.id DESC LIMIT :limit OFFSET :offset',
            ['now' => $now, 'limit' => $limit, 'offset' => $offset],
        );
    }

    /** @return list<array<string, mixed>> newest first, see latest() */
    public function ofMonitor(int $monitorId, int $now, int $limit): array
    {
        return $this->db->all(
            'SELECT id, started_at, ended_at, end_reason, cause, detail, ' . self::DURATION . ' FROM incidents
            WHERE monitor_id = :monitor_id ORDER BY started_at DESC, id DESC LIMIT :limit',
            ['monitor_id' => $monitorId, 'now' => $now, 'limit' => $limit],
        );
    }
}
