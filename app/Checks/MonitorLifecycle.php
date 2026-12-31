<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\Db;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use Closure;

/** Everything that changes the state of a monitor. State, incident and event always change together. */
final readonly class MonitorLifecycle
{
    private const int DAY_SECONDS = 86_400;

    /**
     * @param (Closure(MonitorEvent): void)|null $onEvent called inside the transaction, so it may only write
     *        to the database and must not send anything itself
     */
    public function __construct(
        private Db $db,
        private MonitorRepo $monitors,
        private IncidentRepo $incidents,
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

            $state = MonitorState::after($current, $result->isOk, $checkedAt);
            if ($replacedCheckId !== null) {
                $this->monitors->deleteResult($replacedCheckId);
            }
            $checkId = $this->monitors->addResult($current['id'], $result, $checkedAt);
            $this->monitors->setState(
                $current['id'],
                $state,
                $state->state === $current['state'] ? $current['state_changed_at'] : $checkedAt,
                $checkedAt,
                $runStartedAt + $state->secondsToNextCheck,
            );
            $this->handleEvent($current['id'], $state, $checkedAt);
            if ($result->expiresAt !== null) {
                $this->handleExpiry($current, $result->expiresAt, $checkedAt);
            }

            return new RecordedResult($checkId, $state);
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
            if ($values['target'] !== $monitor['target']) {
                $this->monitors->startOver($monitor['id'], $now);
                $this->incidents->endOpen($monitor['id'], $now, IncidentRepo::END_CHANGED);
            }
        });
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
    private function handleExpiry(array $monitor, int $expiresAt, int $now): void
    {
        $this->monitors->setExpiry($monitor['id'], $expiresAt);
        $isNear = $expiresAt - $now <= ($monitor['settings']['warn_days'] ?? 0) * self::DAY_SECONDS;
        // Without a receiver the warning is left to the cron job.
        if ($this->onEvent === null || !$isNear || $expiresAt <= ($monitor['warned_expires_at'] ?? 0)) {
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
