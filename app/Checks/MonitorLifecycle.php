<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\Db;
use App\Maintenance\Maintenance;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use Closure;

/** Everything that changes the state of a monitor. State, incident and event always change together. */
final readonly class MonitorLifecycle
{
    private const int DAY_SECONDS = 86_400;
    /** After a maintenance window the next check does not wait for the whole interval. */
    private const int MIN_WAIT_SECONDS = 60;

    /**
     * @param (Closure(MonitorEvent): void)|null $onEvent called inside the transaction, so it may only write
     *        to the database and must not send anything itself
     */
    public function __construct(
        private Db $db,
        private MonitorRepo $monitors,
        private IncidentRepo $incidents,
        private Maintenance $maintenance,
        private ?Closure $onEvent = null,
    ) {}

    /**
     * @param array<string, mixed> $monitor as it was when the check started
     * @param int $runStartedAt the next check is planned from here, so that slow checks do not shift it
     * @param int|null $replacedCheckId failed result that a successful retry takes the place of
     * @param bool $isManual counts only as the first success of a monitor that has no state yet
     * @return RecordedResult|null null when the monitor was deleted, paused or changed during the check,
     *         whose result is then dropped, and for a manual check that does not count
     */
    public function record(
        array $monitor,
        CheckResult $result,
        int $checkedAt,
        int $runStartedAt,
        ?int $replacedCheckId = null,
        bool $isManual = false,
    ): ?RecordedResult {
        return $this->db->transaction(function () use (
            $monitor,
            $result,
            $checkedAt,
            $runStartedAt,
            $replacedCheckId,
            $isManual,
        ): ?RecordedResult {
            $current = $this->monitors->find($monitor['id']);
            if (
                $current === null
                || $current['state'] === MonitorRepo::STATE_PAUSED
                || $current['target'] !== $monitor['target']
                || $current['settings'] !== $monitor['settings']
            ) {
                return null;
            }
            if ($isManual && (!$result->isOk || $current['state'] !== MonitorRepo::STATE_PENDING)) {
                return null;
            }

            if ($replacedCheckId !== null) {
                $this->monitors->deleteResult($replacedCheckId);
            }

            // A check that only began or only ended during the maintenance belongs to it as well.
            $maintenanceEnd = $this->maintenance->endOf($current['id'], $runStartedAt, $checkedAt);
            $state = MonitorState::after($current, $result->isOk, $checkedAt, $maintenanceEnd !== null);
            $nextAt = $runStartedAt + $state->secondsToNextCheck;
            if ($maintenanceEnd !== null) {
                $nextAt = min($nextAt, max($maintenanceEnd, $runStartedAt + self::MIN_WAIT_SECONDS));
            }

            return $this->save($current, $state, $result, $checkedAt, $nextAt, $maintenanceEnd !== null);
        });
    }

    /**
     * A call that a monitor waits for. It counts as a successful check, but at most one of them is stored for
     * each interval, however often the calls come.
     *
     * @return bool false when the monitor was deleted
     */
    public function recordPing(int $id, int $now): bool
    {
        return $this->db->transaction(function () use ($id, $now): bool {
            $monitor = $this->monitors->find($id);
            if ($monitor === null) {
                return false;
            }
            $deadline = self::pingDeadline($monitor, $now);
            $this->monitors->savePing($id, $now, $deadline);
            $interval = $monitor['interval_seconds'];
            $isStored = $monitor['state'] === MonitorRepo::STATE_UP
                && intdiv((int) $monitor['last_checked_at'], $interval) === intdiv($now, $interval);
            if ($monitor['state'] !== MonitorRepo::STATE_PAUSED && !$isStored) {
                $isMaintenance = $this->maintenance->endOf($id, $now, $now) !== null;
                $this->save($monitor, MonitorState::after($monitor, true, $now), new CheckResult(true), $now, $deadline, $isMaintenance);
            }

            return true;
        });
    }

    /**
     * Reports that no call came in time. While the outage lasts, this counts as one failed check for each
     * interval, like with every other monitor. A call that was expected during maintenance is excused, and the
     * next one gets a whole interval from the end of the maintenance.
     */
    public function recordMissingPing(int $id, int $now): void
    {
        $this->db->transaction(function () use ($id, $now): void {
            // Read again: a call may have come in since the monitor was found.
            $monitor = $this->monitors->find($id);
            $isWaiting = in_array($monitor['state'] ?? null, [MonitorRepo::STATE_UP, MonitorRepo::STATE_DOWN], true);
            if (!$isWaiting || $monitor['next_check_at'] >= $now) {
                return;
            }
            if ($monitor['state'] === MonitorRepo::STATE_UP) {
                $expectedAt = $monitor['next_check_at'] - $monitor['settings']['grace_seconds'];
                $maintenanceEnd = $this->maintenance->endOf($id, $expectedAt, $now);
                if ($maintenanceEnd !== null) {
                    $this->monitors->setNextCheck($id, self::pingDeadline($monitor, $maintenanceEnd));
                    return;
                }
            }
            // Earlier by the tolerance, because runs do not start on the second.
            $nextAt = $now + $monitor['interval_seconds'] - Runner::TOLERANCE_SECONDS;
            $state = MonitorState::after($monitor, false, $now);
            $isMaintenance = $this->maintenance->endOf($id, $now, $now) !== null;
            $this->save($monitor, $state, new CheckResult(false, error: 'heartbeat_missing'), $now, $nextAt, $isMaintenance);
        });
    }

    /** Ends an open incident without reporting a recovery, because nobody knows whether there was one. */
    public function pause(int $id, int $now): void
    {
        $this->db->transaction(function () use ($id, $now): void {
            $this->monitors->pause($id, $now);
            $this->incidents->endOpen($id, $now, IncidentRepo::END_PAUSED);
        });
    }

    /**
     * With another address the monitor starts over: earlier failures say nothing about the new target.
     *
     * @param array<string, mixed> $monitor before the change
     * @param array<string, mixed> $values see MonitorRepo::create()
     */
    public function update(array $monitor, array $values, int $now): void
    {
        $this->db->transaction(function () use ($monitor, $values, $now): void {
            $this->monitors->update($monitor['id'], $values, $now);
            if ($monitor['heartbeat_token'] !== null) {
                // Whoever calls needs time to change to a new interval as well.
                $this->monitors->setNextCheck($monitor['id'], self::pingDeadline($values, $now));
            }
            if ($values['target'] !== $monitor['target']) {
                $this->monitors->startOver($monitor['id'], $now);
                $this->incidents->endOpen($monitor['id'], $now, IncidentRepo::END_CHANGED);
            }
        });
    }

    /**
     * Stores a result with everything that follows from it. Has to run in a transaction.
     *
     * @param array<string, mixed> $monitor before the check
     */
    private function save(
        array $monitor,
        MonitorState $state,
        CheckResult $result,
        int $checkedAt,
        int $nextCheckAt,
        bool $isMaintenance,
    ): RecordedResult {
        $checkId = $this->monitors->addResult($monitor['id'], $result, $checkedAt, $isMaintenance);
        $this->monitors->setState(
            $monitor['id'],
            $state,
            $state->state === $monitor['state'] ? $monitor['state_changed_at'] : $checkedAt,
            $checkedAt,
            $nextCheckAt,
        );
        $this->handleEvent($monitor['id'], $state, $checkedAt);
        if ($result->expiresAt !== null) {
            $this->handleExpiry($monitor, $result->expiresAt, $checkedAt, $isMaintenance);
        }

        return new RecordedResult($checkId, $state);
    }

    /** @param array<string, mixed> $monitor or the new values for one, see MonitorRepo::create() */
    private static function pingDeadline(array $monitor, int $now): int
    {
        return $now + $monitor['interval_seconds'] + $monitor['settings']['grace_seconds'];
    }

    private function handleEvent(int $monitorId, MonitorState $state, int $now): void
    {
        $incidentId = match ($state->event) {
            MonitorEvent::DOWN => $this->openIncident($monitorId, (int) $state->firstFailedAt),
            MonitorEvent::UP => $this->incidents->endOpen($monitorId, $now, IncidentRepo::END_RECOVERED),
            default => null,
        };
        if ($incidentId !== null && $this->onEvent !== null) {
            ($this->onEvent)(new MonitorEvent((string) $state->event, $monitorId, $incidentId, $now));
        }
    }

    /**
     * Warns once for each certificate. Several servers behind one name can have different ones and answer in
     * turn, so only a certificate that ends later than the last one with a warning counts as new.
     *
     * @param array<string, mixed> $monitor
     */
    private function handleExpiry(array $monitor, int $expiresAt, int $now, bool $isMaintenance): void
    {
        $this->monitors->setExpiry($monitor['id'], $expiresAt);
        $isNear = $expiresAt - $now <= ($monitor['settings']['warn_days'] ?? 0) * self::DAY_SECONDS;
        // Without a receiver the warning is left to the cron job, and during maintenance to the first check after it.
        if ($this->onEvent === null || $isMaintenance || !$isNear || $expiresAt <= ($monitor['warned_expires_at'] ?? 0)) {
            return;
        }
        $this->monitors->setWarnedExpiry($monitor['id'], $expiresAt);
        ($this->onEvent)(new MonitorEvent(MonitorEvent::EXPIRING, $monitor['id'], null, $now));
    }

    /** The first failure of the series names the cause, later ones may only be consequences. */
    private function openIncident(int $monitorId, int $startedAt): int
    {
        $first = $this->monitors->firstFailureSince($monitorId, $startedAt);
        $status = ($first['status_code'] ?? null) === null ? null : "HTTP {$first['status_code']}";

        return $this->incidents->open(
            $monitorId,
            $startedAt,
            $first['error'] ?? 'other',
            $first['detail'] ?? $status,
        );
    }
}
