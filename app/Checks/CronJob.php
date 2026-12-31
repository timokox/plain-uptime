<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\Lock;
use App\Core\LogFiles;
use App\Notify\Dispatcher;
use App\Notify\Notifier;
use App\Notify\ResetMailer;
use App\Repos\CronRunRepo;
use App\Stats\Statistics;
use Closure;

/** One run of the cron job: never two at once, and each one is recorded. */
final readonly class CronJob
{
    /** @param Closure(): int $clock current Unix time */
    public function __construct(
        private Lock $lock,
        private CronRunRepo $runs,
        private Runner $runner,
        private Heartbeats $heartbeats,
        private Notifier $notifier,
        private Dispatcher $dispatcher,
        private ResetMailer $resets,
        private Statistics $statistics,
        private LogFiles $logs,
        private Closure $clock,
    ) {}

    /** @return RunSummary|null null when another run is still busy */
    public function run(string $source, int $budgetSeconds): ?RunSummary
    {
        if (!$this->lock->acquire()) {
            return null;
        }

        try {
            $start = hrtime(true);
            $now = ($this->clock)();
            $id = $this->runs->start($source, $now);
            $secondsLeft = static fn (): float => $budgetSeconds - (hrtime(true) - $start) / 1e9;
            $reserve = max(
                $this->dispatcher->reserve($now, $budgetSeconds),
                $this->resets->reserve($now, $budgetSeconds),
            );
            $summary = $this->runner->run($budgetSeconds - $reserve);
            // With the time of now, because calls kept coming in during the checks.
            $this->heartbeats->findMissing(($this->clock)());
            $this->notifier->remind($now);
            $this->dispatcher->run($now, $secondsLeft);
            $this->resets->run($now, $secondsLeft);
            $this->statistics->maintain($now, $secondsLeft);
            $this->logs->clean($now);
            $this->runs->finish($id, intdiv(hrtime(true) - $start, 1_000_000), $summary->checked, $summary->remaining);

            return $summary;
        } finally {
            $this->lock->release();
        }
    }
}
