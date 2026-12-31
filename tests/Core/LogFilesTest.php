<?php

declare(strict_types=1);

use App\Core\LogFiles;

return [
    'deletes only log files older than three months' => fn () => withTempDir(function (string $directory): void {
        foreach (['app-2026-08.log', 'app-2026-09.log', 'app-2025-12.log', 'app-2026-12.log', 'other-2020-01.log', '.htaccess'] as $name) {
            touch("{$directory}/{$name}");
        }
        new LogFiles($directory)->clean(gmmktime(23, 59, 0, 12, 31, 2026));
        assertSame(
            ['.htaccess', 'app-2026-09.log', 'app-2026-12.log', 'other-2020-01.log'],
            array_values(array_diff(scandir($directory), ['.', '..'])),
        );
        new LogFiles("{$directory}/missing")->clean(0);
    }),

    'shows the end of the newest file' => fn () => withTempDir(function (string $directory): void {
        $logs = new LogFiles($directory);
        assertSame(null, new LogFiles("{$directory}/missing")->latest(5));
        assertSame(null, $logs->latest(5));
        file_put_contents("{$directory}/app-2026-12.log", "\n");
        assertSame(null, $logs->latest(5), 'an empty file');
        file_put_contents("{$directory}/app-2026-11.log", "old\n");
        file_put_contents("{$directory}/app-2026-12.log", "one\ntwo\nthree\n");
        assertSame(['name' => 'app-2026-12.log', 'lines' => ['two', 'three']], $logs->latest(2));
        assertSame(['one', 'two', 'three'], $logs->latest(5)['lines']);
    }),

    'reads only the end of a large file and drops the line that is cut' => fn () => withTempDir(function (string $directory): void {
        file_put_contents("{$directory}/app-2026-12.log", str_repeat(str_repeat('x', 999) . "\n", 200) . "last\n");
        $lines = new LogFiles($directory)->latest(1000)['lines'];
        assertSame('last', end($lines));
        assertSame(999, strlen($lines[0]));
        assertTrue(count($lines) < 70);
    }),
];
