<?php

declare(strict_types=1);

use App\Core\Config;
use App\Release\Package;

$root = dirname(__DIR__, 2);

/** Calls $test with the paths of a project that also contains things nobody should publish. */
$withProject = static function (callable $test) use ($root): void {
    withTempDir(static function (string $directory) use ($test, $root): void {
        $files = [
            ...new Package($root, 'x')->files(),
            'app/Release/Package.php', 'app/.DS_Store', 'app/.idea/workspace.xml', 'bin/build-release.php',
            'config/config.php', 'storage/plain-uptime-1.sqlite', 'storage/logs/app-2026-01.log', 'tests/run.php',
            'build/old.zip', '.git/config', 'notes.md',
        ];
        foreach ($files as $file) {
            @mkdir(dirname("{$directory}/{$file}"), 0700, true);
            file_put_contents("{$directory}/{$file}", 'x');
        }
        symlink($directory . '/config/config.php', $directory . '/app/link.php');
        $test($directory);
    });
};

return [
    'contains everything the application needs' => function () use ($root): void {
        $files = new Package($root, 'x')->files();
        foreach (['public/index.php', 'public/cron.php', 'public/.htaccess', 'bin/cron.php', 'config/app.php', 'storage/.htaccess', 'app/web.php'] as $file) {
            assertTrue(in_array($file, $files, true), $file);
        }
    },

    'leaves out secrets, data, tests and leftovers' => fn () => $withProject(function (string $directory) use ($root): void {
        assertSame(new Package($root, 'x')->files(), new Package($directory, 'x')->files());
    }),

    'every directory outside of public/ is closed to the web' => function () use ($root): void {
        $files = new Package($root, 'x')->files();
        foreach (array_unique(array_map(static fn (string $file): string => explode('/', $file)[0], $files)) as $name) {
            if (is_dir("{$root}/{$name}") && $name !== 'public') {
                assertTrue(in_array("{$name}/.htaccess", $files, true), $name);
            }
        }
    },

    'reports a missing file' => fn () => $withProject(function (string $directory): void {
        unlink($directory . '/LICENSE');
        assertThrows(RuntimeException::class, fn () => new Package($directory, 'x')->files());
    }),

    'finds files that were never added to Git' => fn () => $withProject(function (string $directory): void {
        $package = new Package($directory, 'x');
        file_put_contents($directory . '/.git/index', 'DIRC' . implode("\0", $package->files()) . "\0");
        assertSame([], $package->untracked());

        file_put_contents($directory . '/docs/draft.md', 'x');
        assertSame(['docs/draft.md'], $package->untracked());

        rename($directory . '/.git', $directory . '/elsewhere');
        assertSame([], $package->untracked());
        file_put_contents($directory . '/.git', "gitdir: {$directory}/elsewhere\n");
        assertSame(['docs/draft.md'], $package->untracked());
    }),

    'writes one folder with usable permissions and never replaces a file' => fn () => $withProject(function (string $directory): void {
        if (!class_exists(ZipArchive::class)) {
            throw new SkippedTest('the PHP extension zip is missing');
        }
        $package = new Package($directory, 'plain-uptime');
        $target = $directory . '/release.zip';
        assertSame(count($package->files()), $package->write($target));

        $zip = new ZipArchive();
        $zip->open($target, ZipArchive::RDONLY);
        $modes = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            assertTrue(str_starts_with($name, 'plain-uptime/'), $name);
            $zip->getExternalAttributesIndex($index, $system, $attributes);
            $modes[str_ends_with($name, '/') ? 'directory' : 'file'][($attributes >> 16) & 0777] = true;
        }
        $zip->close();
        assertSame(['directory' => [0755 => true], 'file' => [0644 => true]], $modes);
        assertThrows(RuntimeException::class, fn () => $package->write($target));
    }),

    'the changelog has a section for the current version' => function () use ($root): void {
        $pattern = '/^## ' . preg_quote(Config::get('version'), '/') . '(?: |$)/m';
        assertSame(1, preg_match($pattern, (string) file_get_contents($root . '/CHANGELOG.md')));
    },

    'every bundled library is listed with its licence' => function () use ($root): void {
        $overview = (string) file_get_contents($root . '/docs/licences.md');
        foreach (['lib', 'public/assets/vendor'] as $directory) {
            foreach (glob("{$root}/{$directory}/*", GLOB_ONLYDIR) as $library) {
                $licence = substr($library, strlen($root) + 1) . '/LICENSE.txt';
                assertTrue(is_file("{$root}/{$licence}"), $licence);
                assertTrue(str_contains($overview, $licence), "docs/licences.md does not name {$licence}");
            }
        }
    },
];
