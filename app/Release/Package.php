<?php

declare(strict_types=1);

namespace App\Release;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

/** The ZIP file that operators download. Only bin/build-release.php uses this class, and neither is in the ZIP. */
final readonly class Package
{
    /**
     * Files and directories that belong to it. Anything new in the project stays out until it is listed here, so
     * that no secret or test ends up in a release by accident.
     */
    private const array CONTENT = [
        '.htaccess', 'CHANGELOG.md', 'LICENSE', 'README.md', 'SECURITY.md', 'index.php',
        'app', 'docs', 'lang', 'lib', 'migrations', 'public', 'templates',
        'bin/.htaccess', 'bin/cron.php', 'bin/migrate.php',
        'config/.htaccess', 'config/app.php', 'config/config.sample.php',
        'storage/.htaccess',
    ];
    private const array EXCLUDED = ['app/Release'];
    /** Readable for everybody, writable for the owner, as web servers expect it. */
    private const int FILE_MODE = 0100644;
    private const int DIRECTORY_MODE = 0040755;

    /** @param string $folder the only entry at the top level of the ZIP */
    public function __construct(private string $root, private string $folder)
    {
    }

    /**
     * @return list<string> paths below the project root
     * @throws RuntimeException when something is missing
     */
    public function files(): array
    {
        $files = [];
        foreach (self::CONTENT as $path) {
            $full = "{$this->root}/{$path}";
            match (true) {
                is_dir($full) => array_push($files, ...$this->filesBelow($path)),
                is_file($full) => $files[] = $path,
                default => throw new RuntimeException("Missing: {$path}"),
            };
        }
        sort($files);

        return $files;
    }

    /**
     * Files that would end up in the ZIP although they were never added to Git, such as a draft in docs/. The names
     * are looked up in the index of Git, because running the git command is not an option here. An index that cannot
     * be read or that has a compressed format makes files look unknown, never the other way round.
     *
     * @return list<string> empty as well when the project is no Git checkout
     */
    public function untracked(): array
    {
        $git = "{$this->root}/.git";
        if (!file_exists($git)) {
            return [];
        }
        if (is_file($git)) {
            // A linked worktree only has a file that names the real directory.
            $git = trim(substr((string) file_get_contents($git), strlen('gitdir:')));
        }
        $index = is_file("{$git}/index") ? (string) file_get_contents("{$git}/index") : '';

        return array_values(array_filter(
            $this->files(),
            static fn (string $file): bool => !str_contains($index, "{$file}\0"),
        ));
    }

    /**
     * @param string $target must not exist yet
     * @return int number of files
     */
    public function write(string $target): int
    {
        $files = $this->files();
        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException("Cannot create {$target}");
        }
        foreach ($this->directoriesOf($files) as $directory) {
            $this->check($zip->addEmptyDir($directory) && self::setMode($zip, "{$directory}/", self::DIRECTORY_MODE), $directory);
        }
        foreach ($files as $file) {
            $name = "{$this->folder}/{$file}";
            $this->check($zip->addFile("{$this->root}/{$file}", $name) && self::setMode($zip, $name, self::FILE_MODE), $file);
        }
        $this->check($zip->close(), $target);

        return count($files);
    }

    /** @return list<string> */
    private function filesBelow(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator("{$this->root}/{$directory}", FilesystemIterator::SKIP_DOTS),
            fn (SplFileInfo $file): bool => $this->isWanted($file),
        ));
        foreach ($iterator as $file) {
            $files[] = $this->relative($file);
        }

        return $files;
    }

    private function isWanted(SplFileInfo $file): bool
    {
        // Editors and operating systems leave hidden files behind.
        $isHidden = str_starts_with($file->getFilename(), '.') && $file->getFilename() !== '.htaccess';

        return !$isHidden && !$file->isLink() && !in_array($this->relative($file), self::EXCLUDED, true);
    }

    private function relative(SplFileInfo $file): string
    {
        return str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1));
    }

    /**
     * @param list<string> $files
     * @return list<string> with the folder in front, parents first
     */
    private function directoriesOf(array $files): array
    {
        $directories = [$this->folder];
        foreach ($files as $file) {
            for ($directory = dirname($file); $directory !== '.'; $directory = dirname($directory)) {
                $directories[] = "{$this->folder}/{$directory}";
            }
        }
        $directories = array_values(array_unique($directories));
        sort($directories);

        return $directories;
    }

    private static function setMode(ZipArchive $zip, string $name, int $mode): bool
    {
        return $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, $mode << 16);
    }

    private function check(bool $isDone, string $name): void
    {
        if (!$isDone) {
            throw new RuntimeException("Cannot add to the ZIP file: {$name}");
        }
    }
}
