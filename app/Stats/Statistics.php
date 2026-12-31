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
    public const array PERIODS = [1, 7, 30];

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
        return $this->stats->totals(self::hour($now) - $days * self::DAY, $this->progress() ?? 0, $monitorId);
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
