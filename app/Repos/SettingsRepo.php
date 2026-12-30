<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

final class SettingsRepo
{
    public function __construct(private readonly Db $db)
    {
    }

    public function set(string $name, string $value): void
    {
        $this->db->run(
            'INSERT INTO settings (name, value) VALUES (:name, :value)
             ON CONFLICT (name) DO UPDATE SET value = excluded.value',
            ['name' => $name, 'value' => $value],
        );
    }
}
