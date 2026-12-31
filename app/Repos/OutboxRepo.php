<?php

declare(strict_types=1);

namespace App\Repos;

use App\Checks\MonitorEvent;
use App\Core\Db;

/** Messages on their way to a channel. payload is an array here and JSON in the database. */
final class OutboxRepo
{
    public const string STATUS_PENDING = 'pending';
    public const string STATUS_SENT = 'sent';
    public const string STATUS_FAILED = 'failed';

    /** Failed messages of an incident keep later ones from overtaking them: no "up" before its "down". */
    private const string DUE = "outbox.status = 'pending' AND outbox.next_attempt_at <= :until AND NOT EXISTS (
        SELECT 1 FROM outbox AS earlier WHERE earlier.channel_id = outbox.channel_id
            AND earlier.incident_id = outbox.incident_id AND earlier.id < outbox.id AND earlier.status = 'pending')";

    public function __construct(private readonly Db $db)
    {
    }

    /**
     * Adds a message for every active channel of the monitor. Has to run in the transaction that changes the state.
     *
     * @param int|null $incidentId null when the message is not about an outage
     * @param array<string, mixed> $payload
     */
    public function add(int $monitorId, ?int $incidentId, string $event, array $payload, int $now): void
    {
        $this->insert($monitorId, $incidentId, $event, $payload, $now);
    }

    /**
     * Adds a reminder for every active channel that needs one: nothing about the outage is waiting, and
     * nothing was sent since the reminder was due, for example an alarm that was held up. A single
     * statement, so that the outage cannot end in between.
     *
     * @param array<string, mixed> $payload
     * @param int $sequence minutes from the start of the outage until the reminder was due
     * @param int $dueAt the same moment as a time
     */
    public function addReminder(int $monitorId, int $incidentId, array $payload, int $now, int $sequence, int $dueAt): void
    {
        $this->insert(
            $monitorId,
            $incidentId,
            MonitorEvent::REMINDER,
            $payload,
            $now,
            $sequence,
            "AND EXISTS (SELECT 1 FROM incidents WHERE id = :open_incident_id AND ended_at IS NULL)
            AND NOT EXISTS (SELECT 1 FROM outbox WHERE outbox.channel_id = monitor_channels.channel_id
                AND outbox.incident_id = :same_incident_id AND (status = 'pending' OR sent_at >= :due_at
                    OR (event = :same_event AND sequence >= :same_sequence)))",
            [
                'open_incident_id' => $incidentId,
                'same_incident_id' => $incidentId,
                'due_at' => $dueAt,
                'same_event' => MonitorEvent::REMINDER,
                'same_sequence' => $sequence,
            ],
        );
    }

    /**
     * Once an outage is over, waiting reminders would be wrong and hold up the news of the recovery. Failed ones
     * go as well, because sending them again would make no sense.
     */
    public function deleteOutdatedReminders(): void
    {
        $this->db->run(
            'DELETE FROM outbox WHERE event = :event AND status <> :sent
                AND incident_id IN (SELECT id FROM incidents WHERE ended_at IS NOT NULL)',
            ['event' => MonitorEvent::REMINDER, 'sent' => self::STATUS_SENT],
        );
    }

    /** Reminders that were not sent before a maintenance window began. */
    public function deleteWaitingReminders(int $incidentId): void
    {
        $this->db->run(
            'DELETE FROM outbox WHERE incident_id = :incident_id AND event = :event AND status = :pending',
            ['incident_id' => $incidentId, 'event' => MonitorEvent::REMINDER, 'pending' => self::STATUS_PENDING],
        );
    }

    public function hasDue(int $until): bool
    {
        return $this->db->value('SELECT 1 FROM outbox WHERE ' . self::DUE . ' LIMIT 1', ['until' => $until]) !== null;
    }

    /**
     * @param list<int> $skippedChannelIds
     * @return array<string, mixed>|null the oldest message to send now
     */
    public function nextDue(int $until, array $skippedChannelIds): ?array
    {
        $params = [];
        foreach ($skippedChannelIds as $index => $id) {
            $params["skipped_{$index}"] = $id;
        }
        $skipped = $params === [] ? '' : ' AND channel_id NOT IN (:' . implode(', :', array_keys($params)) . ')';
        $row = $this->db->one(
            'SELECT id, channel_id, monitor_id, incident_id, event, payload, attempts FROM outbox
            WHERE ' . self::DUE . "{$skipped} ORDER BY id LIMIT 1",
            ['until' => $until, ...$params],
        );

        return $row === null ? null : [...$row, 'payload' => json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR)];
    }

    /** Counted before sending, so that a message that crashes the run is not tried again without end. */
    public function startAttempt(int $id, int $nextAttemptAt): void
    {
        $this->db->run(
            'UPDATE outbox SET attempts = attempts + 1, next_attempt_at = :next_attempt_at WHERE id = :id',
            ['next_attempt_at' => $nextAttemptAt, 'id' => $id],
        );
    }

    public function saveSuccess(int $id, int $now): void
    {
        $this->db->run(
            'UPDATE outbox SET status = :sent, sent_at = :now, error = NULL, error_detail = NULL WHERE id = :id',
            ['sent' => self::STATUS_SENT, 'now' => $now, 'id' => $id],
        );
    }

    public function saveError(int $id, string $error, ?string $detail, bool $isFinal): void
    {
        $this->db->run(
            'UPDATE outbox SET status = :status, error = :error, error_detail = :detail WHERE id = :id',
            [
                'status' => $isFinal ? self::STATUS_FAILED : self::STATUS_PENDING,
                'error' => $error,
                'detail' => $detail,
                'id' => $id,
            ],
        );
    }

    /** Gives up messages whose last attempt was cut off. */
    public function failAborted(int $maxAttempts, int $now): void
    {
        $this->db->run(
            'UPDATE outbox SET status = :failed, error = :error
            WHERE status = :pending AND attempts >= :max_attempts AND next_attempt_at <= :now',
            [
                'failed' => self::STATUS_FAILED,
                'error' => 'aborted',
                'pending' => self::STATUS_PENDING,
                'max_attempts' => $maxAttempts,
                'now' => $now,
            ],
        );
    }

    /** @return list<array<string, mixed>> messages with an error, the newest first */
    public function withErrors(int $limit): array
    {
        return $this->db->all(
            'SELECT outbox.id, event, status, attempts, next_attempt_at, outbox.error, outbox.error_detail,
                outbox.created_at, monitor_id, monitors.name AS monitor_name, channel_id,
                notification_channels.name AS channel_name
            FROM outbox JOIN monitors ON monitors.id = monitor_id
                JOIN notification_channels ON notification_channels.id = channel_id
            WHERE status IN (:pending, :failed) AND outbox.error IS NOT NULL ORDER BY outbox.id DESC LIMIT :limit',
            ['pending' => self::STATUS_PENDING, 'failed' => self::STATUS_FAILED, 'limit' => $limit],
        );
    }

    /** Sends a failed message again with the next run. */
    public function retry(int $id, int $now): bool
    {
        return $this->db->run(
            'UPDATE outbox SET status = :pending, attempts = 0, next_attempt_at = :now WHERE id = :id AND status = :failed',
            ['pending' => self::STATUS_PENDING, 'now' => $now, 'id' => $id, 'failed' => self::STATUS_FAILED],
        ) > 0;
    }

    public function deleteOld(int $before): void
    {
        $this->db->run(
            'DELETE FROM outbox WHERE created_at < :before AND status <> :pending',
            ['before' => $before, 'pending' => self::STATUS_PENDING],
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @param string $condition fixed SQL
     * @param array<string, scalar> $params for $condition
     */
    private function insert(
        int $monitorId,
        ?int $incidentId,
        string $event,
        array $payload,
        int $now,
        int $sequence = 0,
        string $condition = '',
        array $params = [],
    ): void {
        $this->db->run(
            "INSERT INTO outbox (channel_id, monitor_id, incident_id, event, sequence, payload, next_attempt_at, created_at)
            SELECT channel_id, monitor_id, :incident_id, :event, :sequence, :payload, :next_attempt_at, :created_at
            FROM monitor_channels JOIN notification_channels ON notification_channels.id = channel_id
            WHERE monitor_id = :monitor_id AND is_enabled = 1 {$condition}",
            [
                'incident_id' => $incidentId,
                'event' => $event,
                'sequence' => $sequence,
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                // At once: the run that creates a message also sends it, if there is time.
                'next_attempt_at' => 0,
                'created_at' => $now,
                'monitor_id' => $monitorId,
                ...$params,
            ],
        );
    }
}
