<?php

declare(strict_types=1);

use App\Core\Lock;
use App\Status\PageCache;

/** Calls $test with a cache and a function that returns a new number each time it renders. */
$with = static fn (callable $test) => withTempDir(static function (string $directory) use ($test): void {
    $count = 0;
    $render = static function () use (&$count): string { return (string) ++$count; };
    $test(new PageCache("{$directory}/cache", "{$directory}/locks"), $render, $directory);
});

return [
    'a copy is used until it expires' => fn () => $with(function (PageCache $cache, Closure $render): void {
        assertSame(['1', '1', '2'], [
            $cache->get(1, 'a', 1_000, $render), $cache->get(1, 'a', 1_029, $render), $cache->get(1, 'a', 1_030, $render),
        ]);
        assertSame('3', $cache->get(1, 'a', 900, $render), 'a copy from the future does not count');
    }),

    'pages and variants never share a copy' => fn () => $with(function (PageCache $cache, Closure $render): void {
        assertSame(['1', '2', '3', '1'], [
            $cache->get(1, 'a', 1_000, $render), $cache->get(1, 'b', 1_000, $render), $cache->get(11, 'a', 1_000, $render), $cache->get(1, 'a', 1_000, $render),
        ]);
        $cache->forget(1);
        assertSame(['4', '3'], [$cache->get(1, 'a', 1_000, $render), $cache->get(11, 'a', 1_000, $render)]);
    }),

    'while one request renders, the others get the old copy' => fn () => $with(function (PageCache $cache, Closure $render, string $directory): void {
        $cache->get(1, 'a', 1_000, $render);
        $lock = new Lock("{$directory}/locks", 'status-1');
        $lock->acquire();
        assertSame('1', $cache->get(1, 'a', 1_200, $render));
        assertSame('2', $cache->get(1, 'a', 1_300, $render), 'too old to be shown');
        assertSame('3', $cache->get(1, 'b', 1_000, $render), 'there is no old copy');
        $lock->release();
        assertSame('4', $cache->get(1, 'a', 1_200, $render));
    }),

    'copies from before a change disappear after a day' => fn () => $with(function (PageCache $cache, Closure $render, string $directory): void {
        $cache->get(1, 'a', 1_000, $render);
        $cache->get(2, 'a', 1_000, $render);
        $cache->get(1, 'b', 90_000, $render);
        assertSame(2, count(glob("{$directory}/cache/*")));
    }),

    'an error while rendering stores nothing and frees the lock' => fn () => $with(function (PageCache $cache, Closure $render): void {
        assertThrows(LogicException::class, fn () => $cache->get(1, 'a', 1_000, static fn () => throw new LogicException()));
        assertSame('1', $cache->get(1, 'a', 1_000, $render));
    }),
];
