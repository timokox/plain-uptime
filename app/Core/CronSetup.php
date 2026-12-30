<?php

declare(strict_types=1);

namespace App\Core;

/** The two ways to set up the cron job, for the operator to copy. */
final class CronSetup
{
    public static function command(string $root): string
    {
        return '* * * * * php ' . self::shellPath($root . '/bin/cron.php');
    }

    /** @param string $origin see Request::origin() */
    public static function url(string $origin, string $basePath, string $token): string
    {
        return $origin . encodePath($basePath) . '/cron.php?token=' . $token;
    }

    /** Quotes a path for the cron line, only if it needs it. */
    private static function shellPath(string $path): string
    {
        return preg_match('#\A[\w/.-]+\z#', $path) === 1 ? $path : "'" . str_replace("'", "'\\''", $path) . "'";
    }
}
