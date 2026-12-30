<?php

declare(strict_types=1);

namespace App\Install;

use RuntimeException;

/** Creates config/config.php in one step and never replaces an existing file. */
final class ConfigWriter
{
    /**
     * @param array<string, mixed> $values
     * @return bool false when the file already exists
     */
    public static function create(string $file, array $values): bool
    {
        // Ends in .php, so that the secrets could not be downloaded even without protection of config/.
        $temporary = dirname($file) . '/new-' . bin2hex(random_bytes(8)) . '.php';
        try {
            self::write($temporary, "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($values, true) . ";\n");
            $isCreated = self::publish($temporary, $file);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        if ($isCreated && function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        return $isCreated;
    }

    private static function write(string $file, string $content): void
    {
        $handle = @fopen($file, 'x');
        if ($handle === false) {
            throw new RuntimeException("Cannot create file: {$file}");
        }
        // Before the content is written. Not every file system supports it.
        @chmod($file, 0600);
        $isWritten = @fwrite($handle, $content) === strlen($content);
        if (!fclose($handle) || !$isWritten) {
            throw new RuntimeException("Cannot write file: {$file}");
        }
    }

    /** Gives the finished file its final name. */
    private static function publish(string $temporary, string $file): bool
    {
        // link() refuses to overwrite, which rename() does not. Some hosts disable it.
        if (function_exists('link') && @link($temporary, $file)) {
            return true;
        }

        // Fallback: claim the name with an empty file first, then replace that file.
        clearstatcache();
        $claim = @fopen($file, 'x');
        if ($claim === false) {
            if (is_file($file)) {
                return false;
            }
            throw new RuntimeException("Cannot create file: {$file}");
        }
        fclose($claim);
        if (!@rename($temporary, $file)) {
            @unlink($file);
            throw new RuntimeException("Cannot rename file to: {$file}");
        }

        return true;
    }
}
