<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/**
 * Public status pages. What visitors get to see comes from monitors() and incidents(), which never select
 * targets, causes or the internal names of monitors.
 */
final class StatusPageRepo
{
    private const string COLUMNS = 'id, slug, title, locale, timezone, is_indexed, revision, password_hash, accent, logo';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> with monitor_count */
    public function all(): array
    {
        return $this->db->all(
            'SELECT ' . self::COLUMNS . ',
                (SELECT COUNT(*) FROM status_page_monitors WHERE status_page_id = status_pages.id) AS monitor_count
            FROM status_pages ORDER BY title COLLATE NOCASE, id',
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one('SELECT ' . self::COLUMNS . ' FROM status_pages WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->db->one('SELECT ' . self::COLUMNS . ' FROM status_pages WHERE slug = :slug', ['slug' => $slug]);
    }

    /**
     * @param array{slug: string, title: string, locale: string, timezone: string, is_indexed: int, password_hash: ?string, accent: ?string, logo: ?string} $values
     * @param array<int, string> $names monitor ID => public name, in the order of the page
     * @return int|null ID of the new page, null when another page has this slug
     */
    public function create(array $values, array $names, int $now): ?int
    {
        return $this->db->transaction(function () use ($values, $names, $now): ?int {
            if ($this->findBySlug($values['slug']) !== null) {
                return null;
            }
            $id = $this->db->insert('status_pages', [...$values, 'created_at' => $now]);
            $this->addMonitors($id, $names);

            return $id;
        });
    }

    /**
     * @param array{slug: string, title: string, locale: string, timezone: string, is_indexed: int, password_hash: ?string, accent: ?string, logo: ?string} $values
     * @param array<int, string> $names see create()
     * @return bool false when another page has this slug
     */
    public function update(int $id, array $values, array $names): bool
    {
        return $this->db->transaction(function () use ($id, $values, $names): bool {
            if (($this->findBySlug($values['slug'])['id'] ?? $id) !== $id) {
                return false;
            }
            $this->db->run(
                'UPDATE status_pages SET slug = :slug, title = :title, locale = :locale, timezone = :timezone,
                    is_indexed = :is_indexed, password_hash = :password_hash, accent = :accent, logo = :logo,
                    revision = revision + 1
                WHERE id = :id',
                [...$values, 'id' => $id],
            );
            $this->db->run('DELETE FROM status_page_monitors WHERE status_page_id = :id', ['id' => $id]);
            $this->addMonitors($id, $names);

            return true;
        });
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM status_pages WHERE id = :id', ['id' => $id]);
    }

    /** @return list<array{id: int, name: string, state: string}> in the order of the page, with public names */
    public function monitors(int $pageId): array
    {
        return $this->db->all(
            'SELECT monitors.id, public_name AS name, state
            FROM status_page_monitors JOIN monitors ON monitors.id = monitor_id
            WHERE status_page_id = :id ORDER BY position, monitors.id',
            ['id' => $pageId],
        );
    }

    /** @return list<array{name: string, started_at: int, ended_at: ?int, duration_seconds: int}> newest first, with public names */
    public function incidents(int $pageId, int $since, int $now, int $limit): array
    {
        return $this->db->all(
            'SELECT public_name AS name, started_at, ended_at, MAX(0, COALESCE(ended_at, :now) - started_at) AS duration_seconds
            FROM status_page_monitors JOIN incidents ON incidents.monitor_id = status_page_monitors.monitor_id
            WHERE status_page_id = :id AND (ended_at IS NULL OR ended_at >= :since)
            ORDER BY started_at DESC, incidents.id DESC LIMIT :limit',
            ['now' => $now, 'id' => $pageId, 'since' => $since, 'limit' => $limit],
        );
    }

    /** @param array<int, string> $names */
    private function addMonitors(int $id, array $names): void
    {
        $position = 0;
        foreach ($names as $monitorId => $name) {
            $this->db->insert('status_page_monitors', [
                'status_page_id' => $id,
                'monitor_id' => $monitorId,
                'public_name' => $name,
                'position' => $position++,
            ]);
        }
    }
}
