<?php

declare(strict_types=1);

namespace App\Core;

use SensitiveParameter;

/**
 * Proof that a visitor may write to the web space: they have to create a file whose name contains a
 * code that only their own browser knows. Whoever can do that could change the database as well.
 */
final class RecoveryCode
{
    private const int SLOT_SECONDS = 3600;

    /** @param string $passwordHash of the user. A new password makes the code useless, even if the file stays. */
    public function __construct(
        private readonly Visitor $visitor,
        #[SensitiveParameter] private readonly string $passwordHash,
        private readonly string $directory,
    ) {}

    /** Name of the file to create. It works for at least one hour and at most two. */
    public function fileName(int $now): string
    {
        return $this->nameInSlot(intdiv($now, self::SLOT_SECONDS));
    }

    public function isProven(int $now): bool
    {
        clearstatcache();

        return array_any($this->files($now), static fn (string $file): bool => is_file($file));
    }

    public function finish(int $now): void
    {
        foreach (array_filter($this->files($now), is_file(...)) as $file) {
            if (!@unlink($file)) {
                error_log('Could not delete the file used to reset the password: ' . basename($file));
            }
        }
    }

    /** @return list<string> */
    private function files(int $now): array
    {
        $slot = intdiv($now, self::SLOT_SECONDS);

        return array_map(
            fn (int $slot): string => $this->directory . '/' . $this->nameInSlot($slot),
            [$slot, $slot - 1],
        );
    }

    private function nameInSlot(int $slot): string
    {
        return 'reset-' . substr($this->visitor->secret("recovery\0{$slot}\0{$this->passwordHash}"), 0, 32) . '.txt';
    }
}
