<?php

declare(strict_types=1);

namespace App\Checks;

/** What the recorded runs say about the cron job. */
final readonly class CronStatus
{
    /** Number of runs to pass to fromRuns(). */
    public const int RUNS = 11;

    /** Hosts sometimes skip a run, so it takes more than one before there is a warning. */
    private const int MISSED_RUNS = 3;
    private const int MIN_SILENCE_SECONDS = 300;
    private const int TOLERANCE_SECONDS = 30;

    private function __construct(
        /** "never", "missing" or "running" */
        public string $state,
        public ?int $lastRunAt,
        /** Usual distance between two runs, null when there are too few. */
        public ?int $intervalSeconds,
    ) {}

    /** @param list<array<string, mixed>> $runs newest first */
    public static function fromRuns(array $runs, int $now): self
    {
        if ($runs === []) {
            return new self('never', null, null);
        }

        $starts = array_column($runs, 'started_at');
        $distances = array_map(
            static fn (int $later, int $earlier): int => $later - $earlier,
            array_slice($starts, 0, -1),
            array_slice($starts, 1),
        );
        sort($distances);
        // The median ignores single outliers, such as a night without cron.
        $interval = $distances[intdiv(count($distances) - 1, 2)] ?? null;
        $silence = max(self::MIN_SILENCE_SECONDS, self::MISSED_RUNS * (int) $interval);

        return new self($now - $starts[0] > $silence ? 'missing' : 'running', $starts[0], $interval);
    }

    /** In whole minutes, at least one. */
    public function intervalMinutes(): ?int
    {
        return $this->intervalSeconds === null ? null : max(1, (int) round($this->intervalSeconds / 60));
    }

    /** Whether the cron job runs too rarely for a monitor with this interval. */
    public function isTooSlowFor(?int $monitorSeconds): bool
    {
        return $this->intervalSeconds !== null && $monitorSeconds !== null
            && $this->intervalSeconds > $monitorSeconds + self::TOLERANCE_SECONDS;
    }
}
