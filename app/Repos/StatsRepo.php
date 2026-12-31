<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;
use App\Stats\Totals;

/**
 * Results summed up per hour and per day, and the clean-up of what they replace. Results from maintenance windows
 * never count, neither here nor in the sums.
 */
final class StatsRepo
{
    private const string FROM_CHECKS = 'COUNT(*) AS checks, SUM(is_ok) AS successes,
        COUNT(CASE WHEN is_ok = 1 THEN response_ms END) AS response_count,
        COALESCE(SUM(CASE WHEN is_ok = 1 THEN response_ms END), 0) AS response_sum,
        MIN(CASE WHEN is_ok = 1 THEN response_ms END) AS response_min,
        MAX(CASE WHEN is_ok = 1 THEN response_ms END) AS response_max';
    private const string FROM_STATS = 'SUM(checks) AS checks, SUM(successes) AS successes,
        SUM(response_count) AS response_count, SUM(response_sum) AS response_sum,
        MIN(response_min) AS response_min, MAX(response_max) AS response_max';
    private const string COLUMNS = 'checks, successes, response_count, response_sum, response_min, response_max';
    private const string REPLACE = 'checks = excluded.checks, successes = excluded.successes,
        response_count = excluded.response_count, response_sum = excluded.response_sum,
        response_min = excluded.response_min, response_max = excluded.response_max';

    public function __construct(private readonly Db $db)
    {
    }

    public function firstCheckAt(): ?int
    {
        // One look into the index per monitor instead of reading all results.
        return $this->db->value(
            'SELECT MIN((SELECT MIN(checked_at) FROM checks WHERE monitor_id = monitors.id)) FROM monitors',
        );
    }

    /** Can be repeated as long as the results of the hour exist. */
    public function sumUpHour(int $start, int $end): void
    {
        // CROSS JOIN keeps SQLite from reading the whole table of results.
        $this->db->run(
            'INSERT INTO stats_hourly (monitor_id, hour_start, ' . self::COLUMNS . ')
            SELECT monitor_id, :hour_start, ' . self::FROM_CHECKS . '
            FROM monitors CROSS JOIN checks ON monitor_id = monitors.id
            WHERE checked_at >= :start AND checked_at < :end AND in_maintenance = 0 GROUP BY monitor_id
            ON CONFLICT (monitor_id, hour_start) DO UPDATE SET ' . self::REPLACE,
            ['hour_start' => $start, 'start' => $start, 'end' => $end],
        );
    }

    /** Can be repeated as long as the hours of the day exist. */
    public function sumUpDay(int $start, int $end): void
    {
        $this->db->run(
            'INSERT INTO stats_daily (monitor_id, day_start, ' . self::COLUMNS . ')
            SELECT monitor_id, :day_start, ' . self::FROM_STATS . ' FROM stats_hourly
            WHERE hour_start >= :start AND hour_start < :end GROUP BY monitor_id
            ON CONFLICT (monitor_id, day_start) DO UPDATE SET ' . self::REPLACE,
            ['day_start' => $start, 'start' => $start, 'end' => $end],
        );
    }

    /**
     * @param int $from full hour
     * @param int $summedUpTo end of the last hour in stats_hourly; single results are used from there on
     * @return array<int, Totals> by monitor ID, without monitors that were not checked
     */
    public function totals(int $from, int $summedUpTo, ?int $monitorId = null): array
    {
        $condition = $monitorId === null ? '' : 'WHERE monitors.id = :monitor_id';
        $rows = $this->db->all(
            'SELECT monitor_id, ' . self::FROM_STATS . ' FROM (
                SELECT monitor_id, ' . self::COLUMNS . '
                FROM monitors CROSS JOIN stats_hourly ON monitor_id = monitors.id
                    AND hour_start >= :from AND hour_start < :summed_up_to ' . $condition . '
                UNION ALL
                SELECT monitor_id, ' . self::FROM_CHECKS . '
                FROM monitors CROSS JOIN checks ON monitor_id = monitors.id AND checked_at >= :checks_from
                    AND in_maintenance = 0
                ' . str_replace(':monitor_id', ':checks_monitor_id', $condition) . ' GROUP BY monitor_id
            ) GROUP BY monitor_id',
            [
                'from' => $from,
                'summed_up_to' => $summedUpTo,
                'checks_from' => max($from, $summedUpTo),
                ...($monitorId === null ? [] : ['monitor_id' => $monitorId, 'checks_monitor_id' => $monitorId]),
            ],
        );

        return array_column(array_map(
            static fn (array $row): array => ['id' => $row['monitor_id'], 'totals' => Totals::fromRow($row)],
            $rows,
        ), 'totals', 'id');
    }

    /**
     * Single results counted in equal slots of time. The first one starts at $from. Slots with nothing but
     * maintenance have no checks.
     *
     * @return list<array{monitor_id: int, slot: int, checks: int, successes: int}>
     */
    public function slots(int $from, int $seconds): array
    {
        return $this->db->all(
            'SELECT monitor_id, (checked_at - :slots_from) / :seconds AS slot, SUM(in_maintenance = 0) AS checks,
                SUM(is_ok = 1 AND in_maintenance = 0) AS successes
            FROM monitors CROSS JOIN checks ON monitor_id = monitors.id AND checked_at >= :from
            GROUP BY monitor_id, slot',
            ['slots_from' => $from, 'seconds' => $seconds, 'from' => $from],
        );
    }

    /**
     * Results per day (UTC) for the monitors of a status page.
     *
     * @param int $from start of a day
     * @param int $summedUpToDay start of the first day that is missing in stats_daily; hours are used from there on
     * @param int $summedUpTo see totals()
     * @return list<array{monitor_id: int, day_start: int, checks: int, successes: int}> without days that have no checks
     */
    public function daysOfPage(int $pageId, int $from, int $summedUpToDay, int $summedUpTo): array
    {
        return $this->db->all(
            'SELECT monitor_id, at - at % 86400 AS day_start, SUM(amount) AS checks, SUM(good) AS successes FROM (
                SELECT stats.monitor_id, day_start AS at, checks AS amount, successes AS good
                FROM status_page_monitors AS shown CROSS JOIN stats_daily AS stats ON stats.monitor_id = shown.monitor_id
                WHERE status_page_id = :page AND day_start >= :from AND day_start < :days_until
                UNION ALL
                SELECT stats.monitor_id, hour_start, checks, successes
                FROM status_page_monitors AS shown CROSS JOIN stats_hourly AS stats ON stats.monitor_id = shown.monitor_id
                WHERE status_page_id = :hours_page AND hour_start >= :hours_from AND hour_start < :hours_until
                UNION ALL
                SELECT checks.monitor_id, checked_at, 1, is_ok
                FROM status_page_monitors AS shown CROSS JOIN checks ON checks.monitor_id = shown.monitor_id
                WHERE status_page_id = :checks_page AND checked_at >= :checks_from AND in_maintenance = 0
            ) GROUP BY monitor_id, day_start',
            [
                'page' => $pageId,
                'from' => $from,
                'days_until' => $summedUpToDay,
                'hours_page' => $pageId,
                'hours_from' => max($from, $summedUpToDay),
                'hours_until' => $summedUpTo,
                'checks_page' => $pageId,
                'checks_from' => max($from, $summedUpTo),
            ],
        );
    }

    /**
     * Average response time in equal slots of time.
     *
     * @param int $summedUpTo see totals(); 0 uses single results only
     * @return array<int, int> slot => milliseconds, without slots that have no successful check
     */
    public function responseTimes(int $monitorId, int $from, int $seconds, int $summedUpTo): array
    {
        return array_column($this->db->all(
            'SELECT (at - :slots_from) / :seconds AS slot, SUM(total) / SUM(amount) AS average FROM (
                SELECT hour_start AS at, response_sum AS total, response_count AS amount FROM stats_hourly
                WHERE monitor_id = :monitor_id AND hour_start >= :from AND hour_start < :summed_up_to
                UNION ALL
                SELECT checked_at, response_ms, 1 FROM checks
                WHERE monitor_id = :checks_monitor_id AND checked_at >= :checks_from AND is_ok = 1
                    AND response_ms IS NOT NULL AND in_maintenance = 0
            ) GROUP BY slot HAVING SUM(amount) > 0',
            [
                'slots_from' => $from,
                'seconds' => $seconds,
                'monitor_id' => $monitorId,
                'from' => $from,
                'summed_up_to' => $summedUpTo,
                'checks_monitor_id' => $monitorId,
                'checks_from' => max($from, $summedUpTo),
            ],
        ), 'average', 'slot');
    }

    /**
     * Deletes about $limit results per monitor at most.
     *
     * @return int number of deleted results
     */
    public function deleteChecks(int $before, int $limit): int
    {
        $deleted = 0;
        foreach ($this->db->all('SELECT id FROM monitors') as ['id' => $id]) {
            $until = $this->db->value(
                'SELECT checked_at FROM checks WHERE monitor_id = :id AND checked_at < :before
                ORDER BY checked_at LIMIT 1 OFFSET :limit',
                ['id' => $id, 'before' => $before, 'limit' => $limit],
            );
            $deleted += $this->db->run(
                'DELETE FROM checks WHERE monitor_id = :id AND checked_at < :until',
                ['id' => $id, 'until' => $until ?? $before],
            );
        }

        return $deleted;
    }

    public function deleteHours(int $before): void
    {
        $this->db->run('DELETE FROM stats_hourly WHERE hour_start < :before', ['before' => $before]);
    }
}
