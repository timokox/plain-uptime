<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Checks\CronStatus;
use App\Core\Config;
use App\Core\CronSetup;
use App\Core\HttpException;
use App\Core\View;
use App\Notify\ChannelForm;
use App\Repos\CronRunRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;
use App\Stats\Statistics;

/** Shows whether the cron job works and how to set it up. */
final class SystemController
{
    private const int SHOWN_RUNS = 20;
    private const int SHOWN_MESSAGES = 20;

    public function __construct(
        private readonly View $view,
        private readonly CronRunRepo $runs,
        private readonly MonitorRepo $monitors,
        private readonly OutboxRepo $outbox,
        private readonly Statistics $statistics,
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
            'messages' => $this->outbox->withErrors(self::SHOWN_MESSAGES),
            'isRetried' => ($_GET['notice'] ?? null) === 'retried',
            'cronCommand' => CronSetup::command(Config::get('root')),
            'cronUrl' => CronSetup::url((string) $this->origin, Config::get('base_path'), Config::get('cron_token')),
        ]);
    }

    /** @param array<string, string> $params */
    public function showData(array $params): string
    {
        return $this->view->render('data', [
            'keptDays' => $this->statistics->keptDays(),
            'keptDaysOptions' => Statistics::KEPT_DAYS,
            'isSaved' => ($_GET['notice'] ?? null) === 'kept',
        ]);
    }

    /** @param array<string, string> $params */
    public function saveKeptDays(array $params): string
    {
        $days = $_POST['kept_days'] ?? null;
        // Only a changed request can contain another value than the list offers.
        if (!in_array($days, array_map(strval(...), Statistics::KEPT_DAYS), true)) {
            throw new HttpException(404);
        }
        $this->statistics->setKeptDays((int) $days);

        return redirect(url('/system/data', ['notice' => 'kept']));
    }

    /** @param array<string, string> $params */
    public function retry(array $params): string
    {
        $ids = ChannelForm::ids([$params['id']]);
        if ($ids === [] || !$this->outbox->retry($ids[0], $this->now)) {
            throw new HttpException(404);
        }

        return redirect(url('/system', ['notice' => 'retried']));
    }
}
