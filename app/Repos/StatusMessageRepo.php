<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/** Messages that the operator writes for a status page. Every change counts as a change of the page. */
final class StatusMessageRepo
{
    public const string STAGE_INVESTIGATING = 'investigating';
    public const string STAGE_IDENTIFIED = 'identified';
    public const string STAGE_MONITORING = 'monitoring';
    /** Ends the message. A later update with another stage opens it again. */
    public const string STAGE_RESOLVED = 'resolved';
    public const array STAGES = [self::STAGE_INVESTIGATING, self::STAGE_IDENTIFIED, self::STAGE_MONITORING, self::STAGE_RESOLVED];

    public function __construct(private readonly Db $db)
    {
    }

    /** @return int ID of the new message */
    public function create(int $pageId, string $title, string $stage, string $body, int $now): int
    {
        return $this->db->transaction(function () use ($pageId, $title, $stage, $body, $now): int {
            $id = $this->db->insert('status_messages', ['status_page_id' => $pageId, 'title' => $title, 'created_at' => $now]);
            $this->insertUpdate($pageId, $id, $stage, $body, $now);

            return $id;
        });
    }

    public function addUpdate(int $pageId, int $id, string $stage, string $body, int $now): void
    {
        $this->db->transaction(fn () => $this->insertUpdate($pageId, $id, $stage, $body, $now));
    }

    public function delete(int $pageId, int $id): void
    {
        $this->db->transaction(function () use ($pageId, $id): void {
            $this->db->run(
                'DELETE FROM status_messages WHERE id = :id AND status_page_id = :page_id',
                ['id' => $id, 'page_id' => $pageId],
            );
            $this->touchPage($pageId);
        });
    }

    /** @return array<string, mixed>|null with updates, see ofPage(); null when the page has no such message */
    public function find(int $pageId, int $id): ?array
    {
        $message = $this->db->one(
            'SELECT id, title, created_at, resolved_at FROM status_messages WHERE id = :id AND status_page_id = :page_id',
            ['id' => $id, 'page_id' => $pageId],
        );

        return $message === null ? null : $this->withUpdates($message);
    }

    public function hasOpen(int $pageId): bool
    {
        return $this->db->value(
            'SELECT 1 FROM status_messages WHERE status_page_id = :page_id AND resolved_at IS NULL LIMIT 1',
            ['page_id' => $pageId],
        ) !== null;
    }

    /**
     * Open messages, and those resolved since $since.
     *
     * @return list<array{id: int, title: string, created_at: int, resolved_at: ?int, updates: list<array{stage: string, body: string, created_at: int}>}>
     *         newest first, and so are their updates
     */
    public function ofPage(int $pageId, int $since, int $limit): array
    {
        return array_map($this->withUpdates(...), $this->db->all(
            'SELECT id, title, created_at, resolved_at FROM status_messages
            WHERE status_page_id = :page_id AND (resolved_at IS NULL OR resolved_at >= :since)
            ORDER BY resolved_at IS NOT NULL, created_at DESC, id DESC LIMIT :limit',
            ['page_id' => $pageId, 'since' => $since, 'limit' => $limit],
        ));
    }

    private function insertUpdate(int $pageId, int $id, string $stage, string $body, int $now): void
    {
        $this->db->insert('status_message_updates', [
            'status_message_id' => $id,
            'stage' => $stage,
            'body' => $body,
            'created_at' => $now,
        ]);
        $this->db->run(
            'UPDATE status_messages SET resolved_at = :resolved_at WHERE id = :id',
            ['resolved_at' => $stage === self::STAGE_RESOLVED ? $now : null, 'id' => $id],
        );
        $this->touchPage($pageId);
    }

    private function touchPage(int $pageId): void
    {
        $this->db->run('UPDATE status_pages SET revision = revision + 1 WHERE id = :id', ['id' => $pageId]);
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    private function withUpdates(array $message): array
    {
        return [...$message, 'updates' => $this->db->all(
            'SELECT stage, body, created_at FROM status_message_updates WHERE status_message_id = :id ORDER BY id DESC',
            ['id' => $message['id']],
        )];
    }
}
