<?php

declare(strict_types=1);

use App\Core\Db;
use App\Core\Lock;
use App\Core\Migrator;

/** Calls $test with a database, the migrator, its directory and its lock. */
$withMigrations = static function (array $files, callable $test): void {
    withTempDir(function (string $directory) use ($files, $test): void {
        foreach ($files as $name => $body) {
            file_put_contents("{$directory}/{$name}", "<?php return static function (App\\Core\\Db \$db): void { {$body} };");
        }
        $db = Db::open(':memory:');
        $test($db, new Migrator($db, $directory, new Lock($directory, 'migrate')), $directory);
    });
};

return [
    'runs pending migrations in order and records them' => fn () => $withMigrations([
        '010_third.php' => '$db->run("INSERT INTO log (step) VALUES (3)");',
        '002_second.php' => '$db->run("INSERT INTO log (step) VALUES (2)");',
        '001_first.php' => '$db->run("CREATE TABLE log (step INTEGER)");',
        'notes.php' => 'throw new LogicException("not a migration");',
    ], function (Db $db, Migrator $migrator): void {
        assertSame(['001_first', '002_second', '010_third'], $migrator->run(1_700_000_000));
        assertSame([2, 3], array_column($db->all('SELECT step FROM log ORDER BY rowid'), 'step'));
        assertSame(
            ['version' => '001_first', 'applied_at' => 1_700_000_000],
            $db->one('SELECT version, applied_at FROM migrations ORDER BY version'),
        );
    }),

    'pending migrations are listed without applying them' => fn () => $withMigrations([
        '002_second.php' => '',
        '001_first.php' => '',
    ], function (Db $db, Migrator $migrator, string $directory): void {
        $migrator->run(1);
        assertSame([], $migrator->pending());
        file_put_contents("{$directory}/004_fourth.php", '');
        file_put_contents("{$directory}/003_third.php", '');
        assertSame(['003_third', '004_fourth'], $migrator->pending());
        assertSame(['003_third', '004_fourth'], $migrator->pending());
    }),

    'a repeated run applies only what is new' => fn () => $withMigrations([
        '001_first.php' => '$db->run("CREATE TABLE a (id INTEGER)");',
    ], function (Db $db, Migrator $migrator, string $directory): void {
        $migrator->run(1);
        assertSame([], $migrator->run(2));
        copy($directory . '/001_first.php', $directory . '/002_second.php');
        file_put_contents(
            $directory . '/002_second.php',
            str_replace('TABLE a', 'TABLE b', file_get_contents($directory . '/001_first.php')),
        );
        assertSame(['002_second'], $migrator->run(3));
    }),

    'a failing migration is rolled back, earlier ones stay' => fn () => $withMigrations([
        '001_first.php' => '$db->run("CREATE TABLE a (id INTEGER)");',
        '002_broken.php' => '$db->run("CREATE TABLE b (id INTEGER)"); throw new DomainException("broken");',
        '003_never.php' => '$db->run("CREATE TABLE c (id INTEGER)");',
    ], function (Db $db, Migrator $migrator): void {
        assertThrows(DomainException::class, fn () => $migrator->run(1));
        assertSame(
            ['a', 'migrations'],
            array_column($db->all("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"), 'name'),
        );
        assertSame('001_first', $db->value('SELECT version FROM migrations'));
        // The lock is free again: the next attempt gets as far as the same error.
        assertThrows(DomainException::class, fn () => $migrator->run(2));
    }),

    'rebuilding a table keeps the rows that refer to it' => fn () => $withMigrations([
        '001_first.php' => '$db->run("CREATE TABLE a (id INTEGER PRIMARY KEY)");
            $db->run("CREATE TABLE b (a_id INTEGER REFERENCES a (id) ON DELETE CASCADE)");
            $db->run("INSERT INTO a (id) VALUES (1)"); $db->run("INSERT INTO b (a_id) VALUES (1)");',
        '002_rebuild.php' => '$db->run("CREATE TABLE a_new (id INTEGER PRIMARY KEY, name TEXT)");
            $db->run("INSERT INTO a_new (id) SELECT id FROM a");
            $db->run("DROP TABLE a"); $db->run("ALTER TABLE a_new RENAME TO a");',
    ], function (Db $db, Migrator $migrator): void {
        $migrator->run(1);
        assertSame(1, $db->value('SELECT COUNT(*) FROM b'));
        assertSame(1, $db->value('PRAGMA foreign_keys'), 'switched on again');
    }),

    'a migration that leaves broken references is rolled back' => fn () => $withMigrations([
        '001_first.php' => '$db->run("CREATE TABLE a (id INTEGER PRIMARY KEY)");
            $db->run("CREATE TABLE b (a_id INTEGER REFERENCES a (id))"); $db->run("INSERT INTO b (a_id) VALUES (7)");',
    ], function (Db $db, Migrator $migrator): void {
        assertThrows(RuntimeException::class, fn () => $migrator->run(1));
        assertSame(0, $db->value('SELECT COUNT(*) FROM migrations'));
        assertSame(1, $db->value('PRAGMA foreign_keys'), 'switched on again');
    }),

    'refuses to run while another migration holds the lock' => fn () => $withMigrations([
        '001_first.php' => '$db->run("CREATE TABLE a (id INTEGER)");',
    ], function (Db $db, Migrator $migrator, string $directory): void {
        $other = new Lock($directory, 'migrate');
        $other->acquire();
        assertThrows(RuntimeException::class, fn () => $migrator->run(1));
        $other->release();
        assertSame(['001_first'], $migrator->run(1));
    }),

    'a file that returns no function is an error' => fn () => withTempDir(function (string $directory): void {
        file_put_contents($directory . '/001_empty.php', '<?php');
        $migrator = new Migrator(Db::open(':memory:'), $directory, new Lock($directory, 'migrate'));
        assertThrows(RuntimeException::class, fn () => $migrator->run(1));
    }),
];
