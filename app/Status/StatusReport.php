<?php

declare(strict_types=1);

namespace App\Status;

use App\Checks\CronStatus;
use App\Repos\CronRunRepo;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Stats\Statistics;
use App\Stats\Totals;

/** Collects what a public status page shows. Nothing in here may reveal a target, a cause or an internal name. */
final readonly class StatusReport
{
    public const int DAYS = 90;
    public const int INCIDENT_DAYS = 30;

    private const int DAY = 86_400;
    private const int MAX_INCIDENTS = 50;
    private const int MAX_MESSAGES = 20;
    /** A day with less uptime counts as an outage, one with more only as a disruption. */
    private const float MIN_UPTIME = 95.0;

    public function __construct(
        private StatusPageRepo $pages,
        private StatusMessageRepo $messages,
        private Statistics $statistics,
        private CronRunRepo $runs,
    ) {}

    public function health(int $pageId, int $now): Health
    {
        return Health::of(array_column($this->pages->monitors($pageId), 'state'), $this->isCurrent($now), $this->messages->hasOpen($pageId));
    }

    /**
     * @return array{
     *     health: Health,
     *     monitors: list<array{name: string, state: string, uptime: ?float, days: list<array{start: int, state: string, uptime: ?float}>, troubled: int}>,
     *     messages: list<array<string, mixed>>,
     *     incidents: list<array{name: string, started_at: int, ended_at: ?int, duration_seconds: int}>,
     *     now: int,
     * }
     */
    public function of(int $pageId, int $now): array
    {
        $isCurrent = $this->isCurrent($now);
        $monitors = $this->pages->monitors($pageId);
        $history = $this->statistics->daysOfPage($pageId, self::DAYS, $now);

        return [
            'health' => Health::of(array_column($monitors, 'state'), $isCurrent, $this->messages->hasOpen($pageId)),
            'monitors' => array_map(static fn (array $monitor): array => self::monitor(
                $monitor['name'],
                $isCurrent ? $monitor['state'] : Health::Unknown->value,
                $history[$monitor['id']] ?? [],
                $now,
            ), $monitors),
            'messages' => $this->messages->ofPage($pageId, $now - self::INCIDENT_DAYS * self::DAY, self::MAX_MESSAGES),
            'incidents' => $this->pages->incidents($pageId, $now - self::INCIDENT_DAYS * self::DAY, $now, self::MAX_INCIDENTS),
            'now' => $now,
        ];
    }

    /**
     * @param array<int, Totals> $totals by start of the day
     * @return array<string, mixed> see of()
     */
    private static function monitor(string $name, string $state, array $totals, int $now): array
    {
        $first = Statistics::firstDay(self::DAYS, $now);
        $days = array_map(static function (int $index) use ($totals, $first): array {
            $start = $first + $index * self::DAY;
            $uptime = ($totals[$start] ?? new Totals())->uptime();

            return ['start' => $start, 'uptime' => $uptime, 'state' => match (true) {
                $uptime === null => 'none',
                $uptime === 100.0 => 'up',
                $uptime >= self::MIN_UPTIME => 'partial',
                default => 'down',
            }];
        }, range(0, self::DAYS - 1));
        $sum = new Totals(
            array_sum(array_map(static fn (Totals $day): int => $day->checks, $totals)),
            array_sum(array_map(static fn (Totals $day): int => $day->successes, $totals)),
        );

        return [
            'name' => $name,
            'state' => $state,
            'uptime' => $sum->uptime(),
            'days' => $days,
            'troubled' => count(array_filter($days, static fn (array $day): bool => in_array($day['state'], ['partial', 'down'], true))),
        ];
    }

    private function isCurrent(int $now): bool
    {
        return CronStatus::fromRuns($this->runs->latest(CronStatus::RUNS), $now)->state === 'running';
    }
}
