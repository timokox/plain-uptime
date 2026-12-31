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
];
