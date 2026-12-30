<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\Lock;
use App\Repos\CronRunRepo;
use Closure;

/** One run of the cron job: never two at once, and each one is recorded. */
final readonly class CronJob
{
    /** @param Closure(): int $clock current Unix time */
    public function __construct(
        private Lock $lock,
        private CronRunRepo $runs,
        private Runner $runner,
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
            $id = $this->runs->start($source, ($this->clock)());
            $summary = $this->runner->run($budgetSeconds);
            $this->runs->finish($id, intdiv(hrtime(true) - $start, 1_000_000), $summary->checked, $summary->remaining);

            return $summary;
        } finally {
            $this->lock->release();
        }
    }
}
