<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Thin wrapper around an SQLite connection. Parameters are always named (":id") and passed separately. */
final class Db
{
    private const int SQLITE_BUSY = 5;

    private function __construct(private readonly PDO $pdo)
    {
    }

    /** Opens the file and creates it if necessary; ":memory:" gives a temporary database. */
    public static function open(string $file): self
    {
        $pdo = new PDO('sqlite:' . $file, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA synchronous = NORMAL');

        return new self($pdo);
    }

    /** Opens the database of an installation. Never creates one, which would hide a wrong path. */
    public static function openExisting(string $file): self
    {
        if (!is_file($file)) {
            throw new RuntimeException("Database file not found: {$file}");
        }

        return self::open($file);
    }

    /** Whether another process kept the database locked for too long. */
    public static function isBusy(PDOException $exception): bool
    {
        // The lower byte is the kind of error, the rest only adds detail.
        return (($exception->errorInfo[1] ?? 0) & 0xff) === self::SQLITE_BUSY;
    }

    /**
     * Asks for write-ahead logging, which is stored in the database file. It does not work on
     * every file system, so the caller gets the mode that is really in use, such as "wal" or "delete".
     */
    public function enableWal(): string
    {
        try {
            return (string) $this->value('PRAGMA journal_mode = WAL');
        } catch (PDOException) {
            return (string) $this->value('PRAGMA journal_mode');
        }
    }

    /**
     * @param array<string, scalar|null> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        return $this->execute($sql, $params)->fetchAll();
    }

    /**
     * @param array<string, scalar|null> $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->execute($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * First column of the first row, null if there is no row.
     *
     * @param array<string, scalar|null> $params
     */
    public function value(string $sql, array $params = []): mixed
    {
        $row = $this->execute($sql, $params)->fetch(PDO::FETCH_NUM);

        return $row === false ? null : $row[0];
    }

    /**
     * @param array<string, scalar|null> $params
     * @return int number of affected rows
     */
    public function run(string $sql, array $params = []): int
    {
        return $this->execute($sql, $params)->rowCount();
    }

    /**
     * @param array<string, scalar|null> $values column => value
     * @return int ID of the new row
     */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        foreach ([$table, ...$columns] as $identifier) {
            if (preg_match('/\A[a-z][a-z0-9_]*\z/', (string) $identifier) !== 1) {
                throw new InvalidArgumentException("Invalid table or column name: {$identifier}");
            }
        }

        $this->execute(
            sprintf('INSERT INTO %s (%s) VALUES (:%s)', $table, implode(', ', $columns), implode(', :', $columns)),
            $values,
        );

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Runs $callback in a transaction that takes the write lock at once. Cannot be nested.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $callback();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (Throwable $exception) {
            try {
                $this->pdo->exec('ROLLBACK');
            } catch (PDOException) {
                // SQLite has already rolled back by itself, for example because the disk is full.
            }
            throw $exception;
        }
    }

    /** @param array<string, scalar|null> $params */
    private function execute(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            // PDOStatement::execute() would send everything as text.
            $statement->bindValue(':' . ltrim($name, ':'), $value, match (true) {
                is_int($value), is_bool($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }
        $statement->execute();

        return $statement;
    }
}
