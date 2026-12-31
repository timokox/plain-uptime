<?php

declare(strict_types=1);

namespace App\Status;

use App\Maintenance\Maintenance;
use App\Repos\MonitorRepo;

/** What a status page says about all of its monitors together. */
enum Health: string
{
    case Up = 'up';
    case Partial = 'partial';
    case Down = 'down';
    case Maintenance = 'maintenance';
    case Unknown = 'unknown';

    /**
     * Monitors that are paused or have not been checked yet do not count.
     *
     * @param list<string> $states see Maintenance::shownState()
     * @param bool $hasOpenMessage the operator reports a problem that the checks may not see
     * @param bool $isCurrent false when the cron job has stopped and the states may be outdated
     */
    public static function of(array $states, bool $isCurrent, bool $hasOpenMessage = false): self
    {
        $down = count(array_keys($states, MonitorRepo::STATE_DOWN, true));
        $up = count(array_keys($states, MonitorRepo::STATE_UP, true));

        $maintained = count(array_keys($states, Maintenance::STATE, true));

        return match (true) {
            !$isCurrent, $down + $up + $maintained === 0 => self::Unknown,
            $down === 0 && $hasOpenMessage => self::Partial,
            $down === 0 => $maintained > 0 ? self::Maintenance : self::Up,
            $up + $maintained === 0 => self::Down,
            default => self::Partial,
        };
    }
}
