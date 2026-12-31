<?php

declare(strict_types=1);

namespace App\Checks;

use App\Repos\MonitorRepo;

/** Decides what the result of a check means for a monitor. Knows neither the database nor the clock. */
final readonly class MonitorState
{
    /** After the first failures the next check comes sooner, to confirm them. */
    private const int CONFIRM_SECONDS = 60;

    private function __construct(
        public string $state,
        public int $failures,
        /** Start of the current series of failures. */
        public ?int $firstFailedAt,
        /** see MonitorEvent, null when nothing changes that anybody has to know */
        public ?string $event,
        public int $secondsToNextCheck,
    ) {}

    /**
     * @param array<string, mixed> $monitor before the check, not paused
     * @param bool $isMaintenance failures are expected then: they start no outage, and only later ones count
     */
    public static function after(array $monitor, bool $isOk, int $checkedAt, bool $isMaintenance = false): self
    {
        $isDown = $monitor['state'] === MonitorRepo::STATE_DOWN;
        $interval = $monitor['interval_seconds'];
        if ($isOk) {
            return new self(MonitorRepo::STATE_UP, 0, null, $isDown ? MonitorEvent::UP : null, $interval);
        }

        if ($isMaintenance && !$isDown) {
            return new self($monitor['state'], 0, null, null, $interval);
        }

        $failures = $monitor['consecutive_failures'] + 1;
        $firstFailedAt = $monitor['first_failed_at'] ?? $checkedAt;
        if ($isDown) {
            return new self(MonitorRepo::STATE_DOWN, $failures, $firstFailedAt, null, $interval);
        }
        if ($failures >= $monitor['confirm_failures']) {
            return new self(MonitorRepo::STATE_DOWN, $failures, $firstFailedAt, MonitorEvent::DOWN, $interval);
        }

        return new self($monitor['state'], $failures, $firstFailedAt, null, min($interval, self::CONFIRM_SECONDS));
    }

    /** Whether to try again within the same run, which sorts out short disturbances. */
    public function needsRetry(): bool
    {
        return $this->state !== MonitorRepo::STATE_DOWN && $this->failures === 1;
    }
}
