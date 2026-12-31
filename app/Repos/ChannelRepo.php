<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/** Notification channels and which monitors use them. templates is an array here and JSON in the database. */
final class ChannelRepo
{
    private const string COLUMNS = 'id, type, name, settings_enc, locale, timezone, is_enabled, is_default,
        templates, last_success_at, error, error_detail';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_map(
            self::decode(...),
            $this->db->all('SELECT ' . self::COLUMNS . ' FROM notification_channels ORDER BY name COLLATE NOCASE, id'),
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->one('SELECT ' . self::COLUMNS . ' FROM notification_channels WHERE id = :id', ['id' => $id]);

        return $row === null ? null : self::decode($row);
    }

    /**
     * @param array<string, scalar> $values name, settings_enc, locale, timezone, is_enabled and is_default
     * @param list<int> $monitorIds monitors that use the channel
     */
    public function create(string $type, array $values, array $monitorIds, int $now): int
    {
        return $this->db->transaction(function () use ($type, $values, $monitorIds, $now): int {
            $id = $this->db->insert('notification_channels', [...$values, 'type' => $type, 'created_at' => $now]);
            $this->link($monitorIds, [$id]);

            return $id;
        });
    }

    /**
     * Messages that wait for a channel are dropped when it is switched off. Later they would only be confusing.
     *
     * @param array<string, scalar> $values see create()
     * @param list<int> $monitorIds
     */
    public function update(int $id, array $values, array $monitorIds): void
    {
        $this->db->transaction(function () use ($id, $values, $monitorIds): void {
            $this->db->run(
                'UPDATE notification_channels SET name = :name, settings_enc = :settings_enc, locale = :locale,
                    timezone = :timezone, is_enabled = :is_enabled, is_default = :is_default,
                    error = NULL, error_detail = NULL
                WHERE id = :id',
                [...$values, 'id' => $id],
            );
            if (!$values['is_enabled']) {
                $this->db->run(
                    'DELETE FROM outbox WHERE channel_id = :id AND status = :pending',
                    ['id' => $id, 'pending' => OutboxRepo::STATUS_PENDING],
                );
            }
            $this->db->run('DELETE FROM monitor_channels WHERE channel_id = :id', ['id' => $id]);
            $this->link($monitorIds, [$id]);
        });
    }

    /** @param array<string, array<string, string>> $templates see TemplateForm */
    public function setTemplates(int $id, array $templates): void
    {
        $this->db->run(
            'UPDATE notification_channels SET templates = :templates WHERE id = :id',
            // As an object even when it is empty, like the default of the column.
            ['templates' => json_encode((object) $templates, JSON_THROW_ON_ERROR), 'id' => $id],
        );
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM notification_channels WHERE id = :id', ['id' => $id]);
    }

    /** @param list<int> $channelIds */
    public function setForMonitor(int $monitorId, array $channelIds): void
    {
        $this->db->transaction(function () use ($monitorId, $channelIds): void {
            $this->db->run('DELETE FROM monitor_channels WHERE monitor_id = :id', ['id' => $monitorId]);
            $this->link([$monitorId], $channelIds);
        });
    }

    /**
     * Links new monitors with the channels that the form for new monitors preselects. Needs a transaction.
     *
     * @param list<int> $monitorIds
     */
    public function addDefaultsTo(array $monitorIds): void
    {
        $this->link($monitorIds, array_column(
            $this->db->all('SELECT id FROM notification_channels WHERE is_default = 1'),
            'id',
        ));
    }

    /** @return list<array<string, mixed>> */
    public function ofMonitor(int $monitorId): array
    {
        return $this->db->all(
            'SELECT id, name, is_enabled FROM notification_channels JOIN monitor_channels ON channel_id = id
            WHERE monitor_id = :id ORDER BY name COLLATE NOCASE, id',
            ['id' => $monitorId],
        );
    }

    /** @return list<int> */
    public function monitorIds(int $channelId): array
    {
        return array_column(
            $this->db->all('SELECT monitor_id FROM monitor_channels WHERE channel_id = :id', ['id' => $channelId]),
            'monitor_id',
        );
    }

    public function saveSuccess(int $id, int $now): void
    {
        $this->db->run(
            'UPDATE notification_channels SET last_success_at = :now, error = NULL, error_detail = NULL WHERE id = :id',
            ['now' => $now, 'id' => $id],
        );
    }

    public function saveError(int $id, string $error, ?string $detail): void
    {
        $this->db->run(
            'UPDATE notification_channels SET error = :error, error_detail = :detail WHERE id = :id',
            ['error' => $error, 'detail' => $detail, 'id' => $id],
        );
    }

    /**
     * @param list<int> $monitorIds
     * @param list<int> $channelIds
     */
    private function link(array $monitorIds, array $channelIds): void
    {
        foreach ($monitorIds as $monitorId) {
            foreach ($channelIds as $channelId) {
                $this->db->insert('monitor_channels', ['monitor_id' => $monitorId, 'channel_id' => $channelId]);
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decode(array $row): array
    {
        return [...$row, 'templates' => json_decode($row['templates'], true, flags: JSON_THROW_ON_ERROR)];
    }
}
