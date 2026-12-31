<?php

declare(strict_types=1);

namespace App\Repos;

use App\Checks\CheckResult;
use App\Checks\MonitorState;
use App\Core\Db;
use SensitiveParameter;

/** A monitor is an array of its columns, with settings as an array instead of JSON. */
final class MonitorRepo
{
    public const string TYPE_HTTP = 'http';

    public const string STATE_PENDING = 'pending';
    public const string STATE_UP = 'up';
    public const string STATE_DOWN = 'down';
    public const string STATE_PAUSED = 'paused';

    private const string COLUMNS = 'id, name, group_name, type, target, settings, interval_seconds, timeout_seconds,
        confirm_failures, reminder_seconds, state, state_changed_at, consecutive_failures, first_failed_at,
        last_checked_at, next_check_at, created_at, heartbeat_token, last_ping_at, expires_at, warned_expires_at';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_map(
            self::decode(...),
            $this->db->all('SELECT ' . self::COLUMNS . ' FROM monitors ORDER BY name COLLATE NOCASE, id'),
        );
    }

    /** @return list<string> */
    public function groups(): array
    {
        return array_column(
            $this->db->all("SELECT DISTINCT group_name FROM monitors WHERE group_name <> '' ORDER BY group_name COLLATE NOCASE"),
            'group_name',
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->one('SELECT ' . self::COLUMNS . ' FROM monitors WHERE id = :id', ['id' => $id]);

        return $row === null ? null : self::decode($row);
    }

    /**
     * @param array{name: string, group_name?: string, target: string, settings: array<string, mixed>, interval_seconds: int,
     *        timeout_seconds: int, confirm_failures: int, reminder_seconds: ?int} $values
     * @param string|null $heartbeatToken only for monitors that wait for calls
     * @return int ID of the new monitor
     */
    public function create(
        string $type,
        array $values,
        int $nextCheckAt,
        int $now,
        #[SensitiveParameter] ?string $heartbeatToken = null,
    ): int {
        return $this->db->insert('monitors', [
            ...self::encode($values),
            'type' => $type,
            'state' => self::STATE_PENDING,
            'next_check_at' => $nextCheckAt,
            'created_at' => $now,
            'heartbeat_token' => $heartbeatToken,
        ]);
    }

    /**
     * A shorter interval applies at once, instead of after the check that was planned with the old one.
     *
     * @param array<string, mixed> $values see create()
     */
    public function update(int $id, array $values, int $now): void
    {
        $this->db->run(
            'UPDATE monitors SET name = :name, group_name = :group_name, target = :target, settings = :settings,
                interval_seconds = :interval_seconds, timeout_seconds = :timeout_seconds,
                confirm_failures = :confirm_failures, reminder_seconds = :reminder_seconds,
                next_check_at = MIN(next_check_at, :latest_check_at)
            WHERE id = :id',
            [...self::encode(['group_name' => '', ...$values]), 'latest_check_at' => $now + $values['interval_seconds'], 'id' => $id],
        );
    }

    public function pause(int $id, int $now): void
    {
        $this->db->run(
            'UPDATE monitors SET state = :paused, state_changed_at = :now WHERE id = :id AND state <> :paused_before',
            ['paused' => self::STATE_PAUSED, 'paused_before' => self::STATE_PAUSED, 'now' => $now, 'id' => $id],
        );
    }

    /** Starts over: the last known state may be long out of date. */
    public function resume(int $id, int $now): void
    {
        $this->reset($id, $now, 'state = :paused');
    }

    /** For a new target. Forgets the certificate and the state, but a paused monitor stays paused. */
    public function startOver(int $id, int $now): void
    {
        $this->db->run('UPDATE monitors SET expires_at = NULL, warned_expires_at = NULL WHERE id = :id', ['id' => $id]);
        $this->reset($id, $now, 'state <> :paused');
    }

    /**
     * Monitors to check, the longest overdue first. Those that wait for calls are not among them.
     *
     * @return list<array<string, mixed>>
     */
    public function due(int $until, int $limit): array
    {
        return array_map(self::decode(...), $this->db->all(
            'SELECT ' . self::COLUMNS . ' FROM monitors
            WHERE next_check_at <= :until AND state <> :paused AND heartbeat_token IS NULL ORDER BY next_check_at, id LIMIT :limit',
            ['until' => $until, 'paused' => self::STATE_PAUSED, 'limit' => $limit],
        ));
    }

    public function idByToken(#[SensitiveParameter] string $token): ?int
    {
        return $this->db->value('SELECT id FROM monitors WHERE heartbeat_token = :token', ['token' => $token]);
    }

    /** @return list<int> monitors whose call should have come before $now. New ones wait for the first without a limit. */
    public function withoutPing(int $now): array
    {
        return array_column($this->db->all(
            'SELECT id FROM monitors WHERE heartbeat_token IS NOT NULL AND next_check_at < :now AND state IN (:up, :down)
            ORDER BY next_check_at, id',
            ['now' => $now, 'up' => self::STATE_UP, 'down' => self::STATE_DOWN],
        ), 'id');
    }

    /** @param int $deadline the next call has to come by then */
    public function savePing(int $id, int $now, int $deadline): void
    {
        $this->db->run('UPDATE monitors SET last_ping_at = :now WHERE id = :id', ['now' => $now, 'id' => $id]);
        $this->setNextCheck($id, $deadline);
    }

    public function setNextCheck(int $id, int $nextCheckAt): void
    {
        $this->db->run('UPDATE monitors SET next_check_at = :next WHERE id = :id', ['next' => $nextCheckAt, 'id' => $id]);
    }

    /** @return int|null in seconds, of the monitors that are not paused; null when there are none */
    public function shortestInterval(): ?int
    {
        return $this->db->value(
            'SELECT MIN(interval_seconds) FROM monitors WHERE state <> :paused',
            ['paused' => self::STATE_PAUSED],
        );
    }

    /** @return int ID of the result */
    public function addResult(int $id, CheckResult $result, int $checkedAt, bool $isMaintenance = false): int
    {
        return $this->db->insert('checks', [
            'monitor_id' => $id,
            'checked_at' => $checkedAt,
            'is_ok' => (int) $result->isOk,
            'response_ms' => $result->responseMs,
            'connect_ms' => $result->connectMs,
            'tls_ms' => $result->tlsMs,
            'status_code' => $result->statusCode,
            'error' => $result->error,
            'detail' => $result->detail,
            'in_maintenance' => (int) $isMaintenance,
        ]);
    }

    public function deleteResult(int $checkId): void
    {
        $this->db->run('DELETE FROM checks WHERE id = :id', ['id' => $checkId]);
    }

    public function setState(int $id, MonitorState $state, ?int $changedAt, int $checkedAt, int $nextCheckAt): void
    {
        $this->db->run(
            'UPDATE monitors SET state = :state, state_changed_at = :changed_at, consecutive_failures = :failures,
                first_failed_at = :first_failed_at, last_checked_at = :checked_at, next_check_at = :next_check_at
            WHERE id = :id',
            [
                'state' => $state->state,
                'changed_at' => $changedAt,
                'failures' => $state->failures,
                'first_failed_at' => $state->firstFailedAt,
                'checked_at' => $checkedAt,
                'next_check_at' => $nextCheckAt,
                'id' => $id,
            ],
        );
    }

    /** @param int $expiresAt end of the certificate */
    public function setExpiry(int $id, int $expiresAt): void
    {
        $this->db->run('UPDATE monitors SET expires_at = :expires_at WHERE id = :id', ['expires_at' => $expiresAt, 'id' => $id]);
    }

    /** @param int $expiresAt end of the certificate that people have been warned about */
    public function setWarnedExpiry(int $id, int $expiresAt): void
    {
        $this->db->run(
            'UPDATE monitors SET warned_expires_at = :expires_at WHERE id = :id',
            ['expires_at' => $expiresAt, 'id' => $id],
        );
    }

    /** @return array<string, mixed>|null */
    public function firstFailureSince(int $id, int $since): ?array
    {
        return $this->db->one(
            'SELECT error, detail, status_code FROM checks
            WHERE monitor_id = :id AND checked_at >= :since AND is_ok = 0 ORDER BY checked_at, id LIMIT 1',
            ['id' => $id, 'since' => $since],
        );
    }

    /** @return list<array<string, mixed>> newest first */
    public function latestResults(int $id, int $limit): array
    {
        return $this->db->all(
            'SELECT checked_at, is_ok, response_ms, status_code, error, in_maintenance FROM checks
            WHERE monitor_id = :id ORDER BY checked_at DESC, id DESC LIMIT :limit',
            ['id' => $id, 'limit' => $limit],
        );
    }

    /** Results and incidents go with it. */
    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM monitors WHERE id = :id', ['id' => $id]);
    }

    /** @param string $condition fixed SQL that uses :paused */
    private function reset(int $id, int $now, string $condition): void
    {
        $this->db->run(
            "UPDATE monitors SET state = :pending, state_changed_at = :changed_at, next_check_at = :next_check_at,
                consecutive_failures = 0, first_failed_at = NULL
            WHERE id = :id AND {$condition}",
            [
                'pending' => self::STATE_PENDING,
                'paused' => self::STATE_PAUSED,
                'changed_at' => $now,
                'next_check_at' => $now,
                'id' => $id,
            ],
        );
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, scalar|null>
     */
    private static function encode(array $values): array
    {
        return [...$values, 'settings' => json_encode($values['settings'], JSON_THROW_ON_ERROR)];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decode(array $row): array
    {
        return [...$row, 'settings' => json_decode($row['settings'], true, flags: JSON_THROW_ON_ERROR)];
    }
}
