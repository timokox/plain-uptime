<?php

declare(strict_types=1);

// Expects $window that repeats, see MaintenanceRepo.
$weekdays = array_map(static fn (int $day): string => t("maintenance.weekday_short.$day"), $window['weekdays']);
echo e(t("maintenance.rule.{$window['repetition']}", [
    'time' => sprintf('%02d:%02d', intdiv($window['start_minute'], 60), $window['start_minute'] % 60),
    'duration' => formatDuration($window['duration_minutes'] * 60),
    'timezone' => $window['timezone'],
    'weekdays' => implode(', ', $weekdays),
    'day' => $window['month_day'] ?? '',
]));
