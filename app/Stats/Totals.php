<?php

declare(strict_types=1);

namespace App\Stats;

/** What the checks of one monitor add up to over a period. Response times are those of successful checks. */
final readonly class Totals
{
    public function __construct(
        public int $checks = 0,
        public int $successes = 0,
        public int $responseCount = 0,
        public int $responseSum = 0,
        public ?int $minMs = null,
        public ?int $maxMs = null,
    ) {}

    /** @param array<string, mixed> $row see StatsRepo */
    public static function fromRow(array $row): self
    {
        return new self(
            $row['checks'],
            $row['successes'],
            $row['response_count'],
            $row['response_sum'],
            $row['response_min'],
            $row['response_max'],
        );
    }

    /**
     * Share of successful checks with two decimals, rounded down: a single failure must not look like 100 %.
     *
     * @return float|null null without any check
     */
    public function uptime(): ?float
    {
        return $this->checks === 0 ? null : intdiv($this->successes * 10_000, $this->checks) / 100;
    }

    public function averageMs(): ?int
    {
        return $this->responseCount === 0 ? null : (int) round($this->responseSum / $this->responseCount);
    }
}
