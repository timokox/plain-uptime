<?php

declare(strict_types=1);

use App\Core\Db;

$openDb = static function (): Db {
    $db = Db::open(':memory:');
    $db->run('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE, amount INTEGER)');
    return $db;
};

return [
    'reads rows, single rows and values with native types' => function () use ($openDb): void {
        $db = $openDb();
        assertSame(1, $db->insert('items', ['name' => 'a', 'amount' => 5]));
        assertSame(2, $db->insert('items', ['name' => 'b', 'amount' => null]));
        assertSame(
            [['name' => 'a', 'amount' => 5], ['name' => 'b', 'amount' => null]],
            $db->all('SELECT name, amount FROM items ORDER BY id'),
        );
        assertSame(['name' => 'a'], $db->one('SELECT name FROM items WHERE id = :id', ['id' => 1]));
        assertSame(null, $db->one('SELECT name FROM items WHERE id = :id', ['id' => 9]));
        assertSame(5, $db->value('SELECT amount FROM items WHERE name = :name', ['name' => 'a']));
        assertSame(null, $db->value('SELECT amount FROM items WHERE name = :name', ['name' => 'x']));
        assertSame([], $db->all('SELECT id FROM items WHERE id > :id', ['id' => 9]));
    },

    'run returns the number of affected rows' => function () use ($openDb): void {
        $db = $openDb();
        $db->insert('items', ['name' => 'a', 'amount' => 1]);
        $db->insert('items', ['name' => 'b', 'amount' => 1]);
        assertSame(2, $db->run('UPDATE items SET amount = :amount', ['amount' => 2]));
        assertSame(0, $db->run('DELETE FROM items WHERE id = :id', ['id' => 9]));
    },

    'parameters keep their type and are never part of the SQL' => function () use ($openDb): void {
        $db = $openDb();
        assertSame('integer', $db->value('SELECT typeof(:value)', ['value' => 1]));
        assertSame(0, $db->value('SELECT :value', ['value' => false]));
        assertSame('text', $db->value('SELECT typeof(:value)', ['value' => '1']));
        assertSame('null', $db->value('SELECT typeof(:value)', ['value' => null]));
        $name = "x'); DROP TABLE items; --";
        $db->insert('items', ['name' => $name]);
        assertSame($name, $db->value('SELECT name FROM items'));
    },

    'insert rejects anything that is not a plain identifier' => function () use ($openDb): void {
        $db = $openDb();
        foreach (['items; DROP TABLE items', 'items ', "items\n", 'Items', '1items', ''] as $table) {
            assertThrows(InvalidArgumentException::class, fn () => $db->insert($table, ['name' => 'a']));
        }
        assertThrows(InvalidArgumentException::class, fn () => $db->insert('items', ['name) --' => 'a']));
        assertThrows(InvalidArgumentException::class, fn () => $db->insert('items', ['a']));
    },

    'transaction commits and returns the result' => function () use ($openDb): void {
        $db = $openDb();
        assertSame('done', $db->transaction(function () use ($db): string {
            $db->insert('items', ['name' => 'a']);
            return 'done';
        }));
        assertSame(1, $db->value('SELECT COUNT(*) FROM items'));
    },

    'transaction rolls back on any Throwable and can be used again' => function () use ($openDb): void {
        $db = $openDb();
        assertThrows(TypeError::class, fn () => $db->transaction(function () use ($db): void {
            $db->insert('items', ['name' => 'a']);
            throw new TypeError('broken');
        }));
        assertSame(0, $db->value('SELECT COUNT(*) FROM items'));
        $db->transaction(fn () => $db->insert('items', ['name' => 'b']));
        assertSame(1, $db->value('SELECT COUNT(*) FROM items'));
    },

    'a nested transaction fails and rolls back the outer one' => function () use ($openDb): void {
        $db = $openDb();
        assertThrows(PDOException::class, fn () => $db->transaction(function () use ($db): void {
            $db->insert('items', ['name' => 'a']);
            $db->transaction(fn () => null);
        }));
        assertSame(0, $db->value('SELECT COUNT(*) FROM items'));
    },

    'transaction holds the write lock from the start' => fn () => withTempDir(function (string $directory): void {
        $db = Db::open($directory . '/test.sqlite');
        $other = Db::open($directory . '/test.sqlite');
        $other->run('PRAGMA busy_timeout = 0');
        $db->transaction(function () use ($other): void {
            assertThrows(PDOException::class, fn () => $other->transaction(fn () => null));
        });
        $other->transaction(fn () => null);
    }),

    'open enables foreign keys and the waiting time' => function (): void {
        $db = Db::open(':memory:');
        assertSame(1, $db->value('PRAGMA foreign_keys'));
        assertSame(5000, $db->value('PRAGMA busy_timeout'));
        assertSame(1, $db->value('PRAGMA synchronous'));
    },

    'enableWal reports the mode really in use' => fn () => withTempDir(function (string $directory): void {
        assertSame('memory', Db::open(':memory:')->enableWal());
        assertSame('wal', Db::open($directory . '/test.sqlite')->enableWal());
    }),

    'a locked database is told apart from other errors' => fn () => withTempDir(function (string $directory): void {
        $db = Db::open("{$directory}/data.sqlite");
        $db->run('CREATE TABLE a (id INTEGER PRIMARY KEY)');
        $db->insert('a', ['id' => 1]);
        assertSame(false, Db::isBusy(assertThrows(PDOException::class, fn () => $db->insert('a', ['id' => 1]))));
        $other = new PDO("sqlite:{$directory}/data.sqlite", options: [PDO::ATTR_TIMEOUT => 0]);
        $db->transaction(function () use ($other): void {
            assertSame(true, Db::isBusy(assertThrows(PDOException::class, fn () => $other->exec('BEGIN IMMEDIATE'))));
        });
    }),
];
