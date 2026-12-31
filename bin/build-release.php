<?php

declare(strict_types=1);

// Usage: php bin/build-release.php [directory]
// Builds the ZIP file for a release, by default in build/. For developers only: needs the PHP extension "zip"
// and is not part of the ZIP file itself. The version comes from config/app.php.

use App\Core\Config;
use App\Release\Package;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$fail = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};

if (!class_exists(ZipArchive::class)) {
    $fail('The PHP extension "zip" is missing.');
}

$root = Config::get('root');
$version = Config::get('version');
if (preg_match('/^## ' . preg_quote($version, '/') . '(?: |$)/m', (string) file_get_contents($root . '/CHANGELOG.md')) !== 1) {
    $fail("CHANGELOG.md has no section for version {$version}.");
}

$directory = $argv[1] ?? $root . '/build';
if (!is_dir($directory) && !@mkdir($directory, 0775, true)) {
    $fail("Cannot create the directory {$directory}");
}
$name = strtolower(str_replace(' ', '-', Config::get('name')));
$target = "{$directory}/{$name}-{$version}.zip";
if (file_exists($target)) {
    $fail("{$target} exists already. Delete it or raise the version in config/app.php.");
}

$package = new Package($root, $name);
$untracked = $package->untracked();
if ($untracked !== []) {
    $fail("These files are not in Git and would end up in the ZIP file:\n" . implode("\n", $untracked));
}
$count = $package->write($target);

echo "{$target}\n{$count} files, ", number_format((int) filesize($target) / 1000), " KB\nSHA-256: ", hash_file('sha256', $target), PHP_EOL;
