<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Proof that a visitor may write to the web space: they have to create a file whose name contains a
 * code that only their own session knows. Whoever can do that could change the database as well.
 */
final class RecoveryCode
{
    private const int LIFETIME_SECONDS = 3600;
    private const string KEY = 'recovery';

    public function __construct(private readonly Session $session, private readonly string $directory)
    {
    }

    /** Name of the file to create. Stays the same for an hour. */
    public function fileName(int $now): string
    {
        $state = $this->session->get(self::KEY);
        if (!is_array($state) || $state['expires_at'] <= $now) {
            $state = ['code' => bin2hex(random_bytes(16)), 'expires_at' => $now + self::LIFETIME_SECONDS];
            $this->session->set(self::KEY, $state);
        }

        return "reset-{$state['code']}.txt";
    }

    public function isProven(int $now): bool
    {
        clearstatcache();

        return is_file($this->directory . '/' . $this->fileName($now));
    }

    /** Makes the code useless, even if the file cannot be deleted. */
    public function finish(int $now): void
    {
        $file = $this->directory . '/' . $this->fileName($now);
        $this->session->set(self::KEY, null);
        if (!@unlink($file)) {
            error_log('Could not delete the file used to reset the password: ' . basename($file));
        }
    }
}
