<?php

declare(strict_types=1);

namespace App\Stats;

use App\Core\Db;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use Closure;

/**
 * Sums up finished hours and days, deletes what is no longer needed and answers what the results add up to.
 * Results are only deleted once they are summed up.
 */
final readonly class Statistics
{
    public const array KEPT_DAYS = [7, 14, 30, 90];
    /** Days a period can cover. */
    public const array PERIODS = [1, 7, 30, 90];
    /** Parts of the last 24 hours in the overview. */
    public const int HISTORY_SLOTS = 48;

    /** Days => length of a slot in the chart, for a few hundred points at most. */
    private const array CHART_SLOTS = [1 => 300, 7 => 3600, 30 => 3 * 3600, 90 => 6 * 3600];
    private const int DEFAULT_KEPT_DAYS = 14;
    private const int KEPT_HOURLY_DAYS = 90;
    private const int HOUR = 3600;
    private const int DAY = 86_400;
    /** Results of "Check now" carry the time of the click and may arrive after the hour has ended. */
    private const int DELAY_SECONDS = 60;
    private const int DELETED_PER_STEP = 1000;
    /** With less time left nothing is started. */
    private const float MIN_SECONDS = 3.0;
    /** End of the last hour that is summed up. */
    private const string PROGRESS = 'stats_summed_up_to';
    private const string KEPT = 'kept_days';

    public function __construct(private Db $db, private StatsRepo $stats, private SettingsRepo $settings)
    {
    }

    /**
     * Continues where the last run stopped, until everything is done or the time is up.
     *
     * @param Closure(): float $secondsLeft
     */
    public function maintain(int $now, Closure $secondsLeft): void
    {
        $lastHour = self::hour($now - self::DELAY_SECONDS);
        // After a clock that was fast, the progress may lie in the future.
        $progress = min($this->progress() ?? self::hour($this->stats->firstCheckAt() ?? $now), $lastHour);
        while ($progress < $lastHour && $secondsLeft() >= self::MIN_SECONDS) {
            $progress = $this->sumUp($progress);
        }

        // Full hours, so that only one run per hour finds something to delete.
        $before = min($progress, self::hour($now) - $this->keptDays() * self::DAY);
        while ($secondsLeft() >= self::MIN_SECONDS && $this->stats->deleteChecks($before, self::DELETED_PER_STEP) > 0);
        $this->stats->deleteHours(min(self::day($progress), self::day($now) - self::KEPT_HOURLY_DAYS * self::DAY));
    }

    /**
     * Begins with a full hour, so a period is up to one hour longer than its name says.
     *
     * @return array<int, Totals> by monitor ID, without monitors that were not checked
     */
    public function totals(int $days, int $now, ?int $monitorId = null): array
    {
        return $this->stats->totals(self::periodStart($days, $now), $this->progress() ?? 0, $monitorId);
    }

    /** Start of the history that the overview shows. It ends with the current half hour. */
    public static function historyStart(int $now): int
    {
        $seconds = intdiv(self::DAY, self::HISTORY_SLOTS);

        return $now - $now % $seconds + $seconds - self::DAY;
    }

    /**
     * The last 24 hours in HISTORY_SLOTS parts.
     *
     * @return array<int, array<int, string>> monitor ID => slot => "up", "down" when a check failed, or "maintenance"
     *         when there was nothing else; slots without checks are missing
     */
    public function history(int $now): array
    {
        $history = [];
        foreach ($this->stats->slots(self::historyStart($now), intdiv(self::DAY, self::HISTORY_SLOTS)) as $row) {
            $history[$row['monitor_id']][$row['slot']] = match (true) {
                $row['checks'] === 0 => 'maintenance',
                $row['checks'] === $row['successes'] => 'up',
                default => 'down',
            };
        }

        return $history;
    }

    /**
     * The last days (UTC) of the monitors on a status page. The current day counts as one of them.
     *
     * @return array<int, array<int, Totals>> monitor ID => start of the day => checks and successes only; days without checks are missing
     */
    public function daysOfPage(int $pageId, int $days, int $now): array
    {
        $progress = $this->progress() ?? 0;
        $result = [];
        foreach ($this->stats->daysOfPage($pageId, self::firstDay($days, $now), self::day($progress), $progress) as $row) {
            $result[$row['monitor_id']][$row['day_start']] = new Totals($row['checks'], $row['successes']);
        }

        return $result;
    }

    /** Start of the first of the last $days days. */
    public static function firstDay(int $days, int $now): int
    {
        return self::day($now) - ($days - 1) * self::DAY;
    }

    /**
     * Points of the chart. Slots without a successful check are null.
     *
     * @param int $days one of PERIODS
     * @return array{times: list<int>, values: list<?int>}
     */
    public function responseTimes(int $monitorId, int $days, int $now): array
    {
        $seconds = self::CHART_SLOTS[$days];
        $from = self::periodStart($days, $now);
        // Hours are too coarse for a single day, and its single results are always there.
        $averages = $this->stats->responseTimes($monitorId, $from, $seconds, $days === 1 ? 0 : $this->progress() ?? 0);
        $slots = range(0, intdiv($now - $from, $seconds));

        return [
            'times' => array_map(static fn (int $slot): int => $from + $slot * $seconds, $slots),
            'values' => array_map(static fn (int $slot): ?int => $averages[$slot] ?? null, $slots),
        ];
    }

    public static function periodStart(int $days, int $now): int
    {
        return self::hour($now) - $days * self::DAY;
    }

    public function keptDays(): int
    {
        return (int) ($this->settings->get(self::KEPT) ?? self::DEFAULT_KEPT_DAYS);
    }

    /** @param int $days one of KEPT_DAYS */
    public function setKeptDays(int $days): void
    {
        $this->settings->set(self::KEPT, (string) $days);
    }

    /** @return int start of the next hour */
    private function sumUp(int $hour): int
    {
        return $this->db->transaction(function () use ($hour): int {
            $end = $hour + self::HOUR;
            $this->stats->sumUpHour($hour, $end);
            if (self::day($end) === $end) {
                $this->stats->sumUpDay($end - self::DAY, $end);
            }
            $this->settings->set(self::PROGRESS, (string) $end);

            return $end;
        });
    }

    private function progress(): ?int
    {
        $progress = $this->settings->get(self::PROGRESS);

        return $progress === null ? null : (int) $progress;
    }

    private static function hour(int $time): int
    {
        return $time - $time % self::HOUR;
    }

    private static function day(int $time): int
    {
        return $time - $time % self::DAY;
    }
}
