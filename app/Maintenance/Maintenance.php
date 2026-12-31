<?php

declare(strict_types=1);

namespace App\Maintenance;

use App\Repos\MaintenanceRepo;
use App\Repos\MonitorRepo;

/** Whether monitors are under maintenance. Always worked out from the windows, never stored as a state. */
final readonly class Maintenance
{
    /** Shown instead of the state of a monitor, see shownState(). */
    public const string STATE = 'maintenance';

    /** Windows that follow each other without a gap could go on forever. */
    private const int MAX_CHAINED = 40;

    public function __construct(private MaintenanceRepo $windows)
    {
    }

    /**
     * Whether a monitor was or is under maintenance at any moment from $from to $until.
     *
     * @return int|null end of the maintenance, null without one. Windows that overlap or follow at once count as one.
     */
    public function endOf(int $monitorId, int $from, int $until): ?int
    {
        return self::end(array_map(self::schedule(...), $this->windows->ofMonitor($monitorId)), $from, $until);
    }

    /** @return array<int, int> ID of each monitor that is under maintenance right now => end, see endOf() */
    public function current(int $now): array
    {
        // Most monitors share their windows with others.
        $known = [];
        $ends = [];
        foreach ($this->windows->byMonitor() as $monitorId => $windows) {
            $key = implode(',', array_column($windows, 'id'));
            $known[$key] ??= [self::end(array_map(self::schedule(...), $windows), $now, $now)];
            $ends[$monitorId] = $known[$key][0];
        }

        return array_filter($ends, is_int(...));
    }

    /**
     * The current or next date of each window that may be announced, for the given monitors only. Says nothing
     * about the name of the window, which is internal.
     *
     * @param list<int> $monitorIds
     * @param int $until dates that start later are left out
     * @return list<array{start: int, end: int, monitors: list<int>}> in order, monitors in the order of $monitorIds
     */
    public function announced(array $monitorIds, int $now, int $until): array
    {
        $dates = [];
        $byMonitor = $this->windows->byMonitor();
        foreach ($monitorIds as $monitorId) {
            foreach ($byMonitor[$monitorId] ?? [] as $window) {
                if ($window['is_announced'] === 1) {
                    $dates[$window['id']] ??= ['date' => self::schedule($window)->next($now), 'monitors' => []];
                    $dates[$window['id']]['monitors'][] = $monitorId;
                }
            }
        }
        $dates = array_filter($dates, static fn (array $one): bool => $one['date'] !== null && $one['date']['start'] <= $until);
        $result = array_map(static fn (array $one): array => [...$one['date'], 'monitors' => $one['monitors']], array_values($dates));
        usort($result, static fn (array $a, array $b): int => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);

        return $result;
    }

    /** An outage from before the maintenance is still one, and a paused monitor is not checked at all. */
    public static function shownState(string $state, ?int $maintenanceEnd): string
    {
        return $maintenanceEnd !== null && in_array($state, [MonitorRepo::STATE_UP, MonitorRepo::STATE_PENDING], true)
            ? self::STATE
            : $state;
    }

    /** @param list<Schedule> $schedules */
    private static function end(array $schedules, int $from, int $until): ?int
    {
        $end = null;
        for ($count = 0; $count < self::MAX_CHAINED; $count++) {
            $ends = [];
            foreach ($schedules as $schedule) {
                array_push($ends, ...array_column($schedule->during($from, $until), 'end'));
            }
            if ($ends === []) {
                break;
            }
            $end = max($ends);
            [$from, $until] = [$end, $end];
        }

        return $end;
    }

    /** @param array<string, mixed> $window */
    private static function schedule(array $window): Schedule
    {
        return new Schedule($window);
    }
}
