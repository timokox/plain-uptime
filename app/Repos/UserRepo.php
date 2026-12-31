<?php

declare(strict_types=1);

namespace App\Repos;

use App\Core\Db;

/**
 * Logging in has to work before an update has changed the database, because the update page needs
 * a login. So the queries here name only columns of the first migration.
 */
final class UserRepo
{
    public const string ROLE_ADMIN = 'admin';

    private const string COLUMNS = 'id, username, email, password_hash, role, locale, timezone';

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

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one('SELECT ' . self::COLUMNS . ' FROM users WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findByUsername(string $username): ?array
    {
        return $this->db->one(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE username = :username',
            ['username' => $username],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->one(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE email = :email COLLATE NOCASE ORDER BY id LIMIT 1',
            ['email' => $email],
        );
    }

    /** @return array<string, mixed>|null the administrator who was created first */
    public function firstAdmin(): ?array
    {
        return $this->db->one(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE role = :role ORDER BY id LIMIT 1',
            ['role' => self::ROLE_ADMIN],
        );
    }

    public function anyPasswordHash(): string
    {
        return (string) $this->db->value('SELECT password_hash FROM users ORDER BY id LIMIT 1');
    }

    public function setAccount(int $id, string $username, string $email): void
    {
        $this->db->run(
            'UPDATE users SET username = :username, email = :email WHERE id = :id',
            ['username' => $username, 'email' => $email, 'id' => $id],
        );
    }

    public function setPreferences(int $id, string $locale, string $timezone): void
    {
        $this->db->run(
            'UPDATE users SET locale = :locale, timezone = :timezone WHERE id = :id',
            ['locale' => $locale, 'timezone' => $timezone, 'id' => $id],
        );
    }

    public function setPasswordHash(int $id, string $passwordHash): void
    {
        $this->db->run(
            'UPDATE users SET password_hash = :password_hash WHERE id = :id',
            ['password_hash' => $passwordHash, 'id' => $id],
        );
    }
}
