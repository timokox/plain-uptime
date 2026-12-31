<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/**
 * Maintenance windows. A window is an array of its columns, with weekdays as a list of numbers. It applies to
 * single monitors and to all monitors that have the name of one of its groups at the moment.
 */
final class MaintenanceRepo
{
    private const string COLUMNS = 'id, name, repetition, timezone, starts_at, ends_at, start_minute, duration_minutes,
        weekdays, month_day, is_announced';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> with monitor_count, the number of monitors a window applies to right now */
    public function all(): array
    {
        return array_map(self::decode(...), $this->db->all(
            'SELECT ' . self::COLUMNS . ', (
                SELECT COUNT(*) FROM monitors
                WHERE EXISTS (SELECT 1 FROM maintenance_monitors
                        WHERE maintenance_window_id = maintenance_windows.id AND monitor_id = monitors.id)
                    OR EXISTS (SELECT 1 FROM maintenance_groups
                        WHERE maintenance_window_id = maintenance_windows.id AND group_name = monitors.group_name)
            ) AS monitor_count
            FROM maintenance_windows ORDER BY name COLLATE NOCASE, id',
        ));
    }

    /** @return array<string, mixed>|null with monitors (list of IDs) and groups (list of names) */
    public function find(int $id): ?array
    {
        $row = $this->db->one('SELECT ' . self::COLUMNS . ' FROM maintenance_windows WHERE id = :id', ['id' => $id]);

        return $row === null ? null : [
            ...self::decode($row),
            'monitors' => array_column($this->db->all(
                'SELECT monitor_id FROM maintenance_monitors WHERE maintenance_window_id = :id ORDER BY monitor_id',
                ['id' => $id],
            ), 'monitor_id'),
            'groups' => array_column($this->db->all(
                'SELECT group_name FROM maintenance_groups WHERE maintenance_window_id = :id ORDER BY group_name',
                ['id' => $id],
            ), 'group_name'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function ofMonitor(int $monitorId): array
    {
        return array_map(self::decode(...), $this->db->all(
            'SELECT ' . self::COLUMNS . ' FROM maintenance_windows WHERE id IN (
                SELECT maintenance_window_id FROM maintenance_monitors WHERE monitor_id = :monitor_id
                UNION
                SELECT maintenance_window_id FROM maintenance_groups JOIN monitors ON monitors.group_name = maintenance_groups.group_name
                WHERE monitors.id = :group_monitor_id
            ) ORDER BY id',
            ['monitor_id' => $monitorId, 'group_monitor_id' => $monitorId],
        ));
    }

    /** @return array<int, list<array<string, mixed>>> monitor ID => its windows; monitors without any are missing */
    public function byMonitor(): array
    {
        $windows = array_column(array_map(
            self::decode(...),
            $this->db->all('SELECT ' . self::COLUMNS . ' FROM maintenance_windows'),
        ), null, 'id');
        $result = [];
        foreach ($this->db->all(
            'SELECT monitor_id, maintenance_window_id AS window_id FROM maintenance_monitors
            UNION
            SELECT monitors.id, maintenance_window_id FROM maintenance_groups JOIN monitors ON monitors.group_name = maintenance_groups.group_name
            ORDER BY monitor_id, window_id',
        ) as $row) {
            // One that was added between the two queries is missing.
            if (isset($windows[$row['window_id']])) {
                $result[$row['monitor_id']][] = $windows[$row['window_id']];
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $values all columns except for id
     * @param list<int> $monitorIds
     * @param list<string> $groups
     */
    public function create(array $values, array $monitorIds, array $groups, int $now): int
    {
        return $this->db->transaction(function () use ($values, $monitorIds, $groups, $now): int {
            $id = $this->db->insert('maintenance_windows', [...self::encode($values), 'created_at' => $now]);
            $this->assign($id, $monitorIds, $groups);
            $this->touchPages();

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $values see create()
     * @param list<int> $monitorIds
     * @param list<string> $groups
     */
    public function update(int $id, array $values, array $monitorIds, array $groups): void
    {
        $this->db->transaction(function () use ($id, $values, $monitorIds, $groups): void {
            $this->db->run(
                'UPDATE maintenance_windows SET name = :name, repetition = :repetition, timezone = :timezone,
                    starts_at = :starts_at, ends_at = :ends_at, start_minute = :start_minute,
                    duration_minutes = :duration_minutes, weekdays = :weekdays, month_day = :month_day,
                    is_announced = :is_announced
                WHERE id = :id',
                [...self::encode($values), 'id' => $id],
            );
            $this->db->run('DELETE FROM maintenance_monitors WHERE maintenance_window_id = :id', ['id' => $id]);
            $this->db->run('DELETE FROM maintenance_groups WHERE maintenance_window_id = :id', ['id' => $id]);
            $this->assign($id, $monitorIds, $groups);
            $this->touchPages();
        });
    }

    public function delete(int $id): void
    {
        $this->db->transaction(function () use ($id): void {
            $this->db->run('DELETE FROM maintenance_windows WHERE id = :id', ['id' => $id]);
            $this->touchPages();
        });
    }

    /** Makes the stored copies of all status pages invalid: which ones show a monitor of the window may have changed. */
    private function touchPages(): void
    {
        $this->db->run('UPDATE status_pages SET revision = revision + 1');
    }

    /**
     * @param list<int> $monitorIds
     * @param list<string> $groups
     */
    private function assign(int $id, array $monitorIds, array $groups): void
    {
        foreach ($monitorIds as $monitorId) {
            $this->db->insert('maintenance_monitors', ['maintenance_window_id' => $id, 'monitor_id' => $monitorId]);
        }
        foreach ($groups as $group) {
            $this->db->insert('maintenance_groups', ['maintenance_window_id' => $id, 'group_name' => $group]);
        }
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, scalar|null>
     */
    private static function encode(array $values): array
    {
        return [...$values, 'weekdays' => $values['weekdays'] === [] ? null : implode(',', $values['weekdays'])];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decode(array $row): array
    {
        return [...$row, 'weekdays' => $row['weekdays'] === null ? [] : array_map(intval(...), explode(',', $row['weekdays']))];
    }
}
