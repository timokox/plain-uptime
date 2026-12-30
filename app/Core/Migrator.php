<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Applies the numbered files in migrations/ once and in order. */
final class Migrator
{
    public function __construct(
        private readonly Db $db,
        private readonly string $directory,
        private readonly Lock $lock,
    ) {}

    /**
     * Each migration and its record share one transaction: a failing one leaves no trace,
     * the ones before it stay applied.
     *
     * @return list<string> names of the migrations applied now
     * @throws HttpException 409 while another run is in progress
     */
    public function run(int $now): array
    {
        if (!$this->lock->acquire()) {
            throw new HttpException(409, message: 'Another migration is already running.', textKey: 'update.busy');
        }

        try {
            $this->db->run(
                'CREATE TABLE IF NOT EXISTS migrations (version TEXT PRIMARY KEY, applied_at INTEGER NOT NULL)'
            );
            $pending = $this->pending();
            foreach ($pending as $version) {
                $this->apply($version, $now);
            }

            return $pending;
        } finally {
            $this->lock->release();
        }
    }

    /**
     * Needs the table that run() creates, so it is only for existing installations.
     *
     * @return list<string> names of the migrations that have not been applied yet, in order
     */
    public function pending(): array
    {
        $applied = array_column($this->db->all('SELECT version FROM migrations'), 'version');

        return array_values(array_diff($this->available(), $applied));
    }

    private function apply(string $version, int $now): void
    {
        $migration = require "{$this->directory}/{$version}.php";
        if (!is_callable($migration)) {
            throw new RuntimeException("Migration does not return a function: {$version}");
        }

        // Rebuilding a table drops the old one, which would delete all rows that refer to it.
        // SQLite ignores this setting inside a transaction, so it is switched off before.
        $this->db->run('PRAGMA foreign_keys = OFF');
        try {
            $this->db->transaction(function () use ($migration, $version, $now): void {
                $migration($this->db);
                if ($this->db->all('PRAGMA foreign_key_check') !== []) {
                    throw new RuntimeException("Migration leaves broken references: {$version}");
                }
                $this->db->insert('migrations', ['version' => $version, 'applied_at' => $now]);
            });
        } finally {
            $this->db->run('PRAGMA foreign_keys = ON');
        }
    }

    /** @return list<string> file names without extension, in order */
    private function available(): array
    {
        $names = array_map(
            static fn (string $file): string => basename($file, '.php'),
            // scandir() instead of glob(), which treats brackets in the path as a pattern.
            array_filter(
                scandir($this->directory) ?: [],
                static fn (string $file): bool => preg_match('/\A\d{3}_[a-z0-9_]+\.php\z/', $file) === 1,
            ),
        );
        sort($names, SORT_STRING);

        return $names;
    }
}
