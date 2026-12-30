<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

final class UserRepo
{
    public const string ROLE_ADMIN = 'admin';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return int ID of the new user */
    public function create(
        string $username,
        string $email,
        string $passwordHash,
        string $role,
        string $locale,
        int $now,
    ): int {
        return $this->db->insert('users', [
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role,
            'locale' => $locale,
            'created_at' => $now,
        ]);
    }
}
