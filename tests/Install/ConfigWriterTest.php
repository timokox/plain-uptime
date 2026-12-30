<?php

declare(strict_types=1);

use App\Install\ConfigWriter;

return [
    'writes a private file that returns the values' => fn () => withTempDir(function (string $directory): void {
        $values = ['locale' => 'en', 'app_key' => "quote ' and \\ backslash", 'pretty_urls' => true];
        assertSame(true, ConfigWriter::create($directory . '/config.php', $values));
        assertSame($values, require $directory . '/config.php');
        assertSame(0600, fileperms($directory . '/config.php') & 0777);
        assertSame(['config.php'], array_values(array_diff(scandir($directory), ['.', '..'])));
    }),

    'never overwrites an existing file' => fn () => withTempDir(function (string $directory): void {
        file_put_contents($directory . '/config.php', 'original');
        assertSame(false, ConfigWriter::create($directory . '/config.php', ['locale' => 'en']));
        assertSame('original', file_get_contents($directory . '/config.php'));
        assertSame(['config.php'], array_values(array_diff(scandir($directory), ['.', '..'])));
    }),

    'reports a directory it cannot write to' => fn () => withTempDir(function (string $directory): void {
        assertThrows(RuntimeException::class, fn () => ConfigWriter::create($directory . '/missing/config.php', []));
    }),
];
