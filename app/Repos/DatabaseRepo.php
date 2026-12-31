<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/** Facts about the database itself, for the system page. */
final readonly class DatabaseRepo
{
    public function __construct(private Db $db)
    {
    }

    /** Version of the SQLite library that PHP uses. */
    public function version(): string
    {
        return $this->db->value('SELECT sqlite_version()');
    }

    public function monitorCount(): int
    {
        return $this->db->value('SELECT COUNT(*) FROM monitors');
    }

    /** Single results that have not been summed up and deleted yet. */
    public function resultCount(): int
    {
        return $this->db->value('SELECT COUNT(*) FROM checks');
    }
}
