<?php

declare(strict_types=1);

use App\Core\Lock;

return [
    'only one holder at a time' => fn () => withTempDir(function (string $directory): void {
        $first = new Lock($directory . '/locks', 'job');
        $second = new Lock($directory . '/locks', 'job');
        assertSame(true, $first->acquire());
        assertSame(true, is_file($directory . '/locks/job.lock'));
        assertSame(false, $second->acquire());
        assertSame(false, $first->acquire());
        $first->release();
        assertSame(true, $second->acquire());
        $second->release();
    }),

    'different names do not block each other' => fn () => withTempDir(function (string $directory): void {
        $first = new Lock($directory, 'one');
        $second = new Lock($directory, 'two');
        assertSame(true, $first->acquire());
        assertSame(true, $second->acquire());
    }),

    'releasing a lock that is not held does nothing' => fn () => withTempDir(function (string $directory): void {
        $holder = new Lock($directory, 'job');
        $holder->acquire();
        (new Lock($directory, 'job'))->release();
        assertSame(false, (new Lock($directory, 'job'))->acquire());
    }),

    'a directory that cannot be created is an error, not a busy lock' => fn () => withTempDir(
        function (string $directory): void {
            file_put_contents($directory . '/file', '');
            assertThrows(RuntimeException::class, fn () => (new Lock($directory . '/file/locks', 'job'))->acquire());
        },
    ),
];
