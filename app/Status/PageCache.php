<?php

declare(strict_types=1);

namespace App\Status;

use App\Core\Lock;
use Closure;

/**
 * Rendered status pages, stored as files for a short time. When a copy has expired, one request renders a new
 * one while the others still get the old one. Without a writable directory every request renders for itself.
 */
final readonly class PageCache
{
    public const int SECONDS = 30;

    /** Older copies are never shown, not even while a new one is being rendered. */
    private const int MAX_STALE_SECONDS = 300;
    private const int KEPT_SECONDS = 86_400;

    public function __construct(private string $directory, private string $lockDirectory)
    {
    }

    /**
     * @param string $variant everything the content depends on besides the time
     * @param Closure(): string $render
     */
    public function get(int $pageId, string $variant, int $now, Closure $render): string
    {
        $file = "{$this->directory}/status-{$pageId}-" . hash('sha256', $variant) . '.html';
        $copy = self::read($file, $now, self::SECONDS);
        if ($copy !== null) {
            return $copy;
        }

        $lock = new Lock($this->lockDirectory, "status-{$pageId}");
        if (!$lock->acquire()) {
            return self::read($file, $now, self::MAX_STALE_SECONDS) ?? $render();
        }
        try {
            // Somebody else may have finished in the meantime.
            $copy = self::read($file, $now, self::SECONDS);
            if ($copy === null) {
                $copy = $render();
                $this->write($file, $copy, $now);
                $this->deleteOld($pageId, $now);
            }

            return $copy;
        } finally {
            $lock->release();
        }
    }

    /** Removes all copies of a page. */
    public function forget(int $pageId): void
    {
        foreach ($this->files($pageId) as $file) {
            @unlink($file);
        }
    }

    private static function read(string $file, int $now, int $seconds): ?string
    {
        clearstatcache(true, $file);
        $storedAt = @filemtime($file);
        // Copies from the future come from a clock that was wrong.
        if ($storedAt === false || $storedAt > $now || $now - $storedAt >= $seconds) {
            return null;
        }
        $content = @file_get_contents($file);

        return $content === false || $content === '' ? null : $content;
    }

    private function write(string $file, string $content, int $now): void
    {
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }
        // Renamed when complete, so that nobody reads half a page. The time is set, because the clock of a
        // network drive may differ.
        $temporary = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $isStored = @file_put_contents($temporary, $content) === strlen($content)
            && @touch($temporary, $now)
            && @rename($temporary, $file);
        if (!$isStored) {
            @unlink($temporary);
            error_log("Cannot store a status page in {$this->directory}");
        }
    }

    /** Copies from before a change or an update, and what aborted requests have left behind. */
    private function deleteOld(int $pageId, int $now): void
    {
        foreach ($this->files($pageId) as $file) {
            if ((int) @filemtime($file) < $now - self::KEPT_SECONDS) {
                @unlink($file);
            }
        }
    }

    /** @return list<string> */
    private function files(int $pageId): array
    {
        $names = @scandir($this->directory);
        $isOfPage = static fn (string $name): bool => str_starts_with($name, "status-{$pageId}-");

        return array_map(
            fn (string $name): string => "{$this->directory}/{$name}",
            array_values(array_filter($names === false ? [] : $names, $isOfPage)),
        );
    }
}
