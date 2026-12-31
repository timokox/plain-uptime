<?php

declare(strict_types=1);

namespace App\Maintenance;

use App\Repos\MaintenanceRepo;

/** Whether monitors are under maintenance. Always worked out from the windows, never stored as a state. */
final readonly class Maintenance
{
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
