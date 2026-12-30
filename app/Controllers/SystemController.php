<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Checks\CronStatus;
use App\Core\Config;
use App\Core\CronSetup;
use App\Core\View;
use App\Repos\CronRunRepo;
use App\Repos\MonitorRepo;

/** Shows whether the cron job works and how to set it up. */
final class SystemController
{
    private const int SHOWN_RUNS = 20;

    public function __construct(
        private readonly View $view,
        private readonly CronRunRepo $runs,
        private readonly MonitorRepo $monitors,
        private readonly ?string $origin,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        // The page contains the secret token.
        header('Cache-Control: no-store');
        $runs = $this->runs->latest(self::SHOWN_RUNS);

        $cron = CronStatus::fromRuns(array_slice($runs, 0, CronStatus::RUNS), $this->now);

        return $this->view->render('system', [
            'cron' => $cron,
            'isCronTooSlow' => $cron->isTooSlowFor($this->monitors->shortestInterval()),
            'runs' => $runs,
            'cronCommand' => CronSetup::command(Config::get('root')),
            'cronUrl' => CronSetup::url((string) $this->origin, Config::get('base_path'), Config::get('cron_token')),
        ]);
    }
}
