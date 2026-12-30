<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use UnexpectedValueException;

/** Application settings. The only class with static state. */
final class Config
{
    private const array DEFAULTS = [
        'debug' => false,
        'locale' => 'de',
        'timezone' => 'UTC',
        'pretty_urls' => false,
        'base_path' => '',
        'trusted_proxies' => [],
        'allow_private_targets' => false,
        'cron_seconds' => 50,
        'parallel_checks' => 10,
        // File name inside storage/ and two secrets, all written by the installer.
        'database' => '',
        'app_key' => '',
        'cron_token' => '',
    ];

    /** @var array<string, mixed> */
    private static array $values = [];

    /**
     * Later sources win: defaults, config/app.php, config/config.php.
     * Tests ignore the local file, so that they do not depend on a real installation.
     */
    public static function load(string $root, bool $isLocalFileIgnored = false): void
    {
        $localFile = $root . '/config/config.php';
        $isInstalled = !$isLocalFileIgnored && is_file($localFile);

        self::$values = [
            ...self::DEFAULTS,
            ...self::readFile($root . '/config/app.php'),
            ...($isInstalled ? self::readFile($localFile) : []),
            'root' => $root,
            'installed' => $isInstalled,
        ];
    }

    public static function get(string $key): mixed
    {
        if (!array_key_exists($key, self::$values)) {
            throw new InvalidArgumentException("Unknown configuration key: {$key}");
        }

        return self::$values[$key];
    }

    public static function set(string $key, mixed $value): void
    {
        self::$values[$key] = $value;
    }

    /** @return array<string, mixed> */
    private static function readFile(string $file): array
    {
        $values = require $file;

        if (!is_array($values)) {
            throw new UnexpectedValueException("Configuration file must return an array: {$file}");
        }

        return $values;
    }
}
