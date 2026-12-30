<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Lock file against overlapping runs. The operating system releases it when the process ends. */
final class Lock
{
    /** @var resource|null */
    private $handle = null;

    public function __construct(private readonly string $directory, private readonly string $name)
    {
    }

    /** Never waits. Returns false when somebody else, or this object, already holds the lock. */
    public function acquire(): bool
    {
        if ($this->handle !== null) {
            return false;
        }

        // The second is_dir() covers another process creating the directory at the same moment.
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new RuntimeException("Cannot create lock directory: {$this->directory}");
        }

        $file = "{$this->directory}/{$this->name}.lock";
        $handle = @fopen($file, 'c');
        if ($handle === false) {
            throw new RuntimeException("Cannot open lock file: {$file}");
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return false;
        }
        $this->handle = $handle;

        return true;
    }

    /** The file stays: deleting it would let two processes lock two different files of the same name. */
    public function release(): void
    {
        if ($this->handle !== null) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
            $this->handle = null;
        }
    }
}
