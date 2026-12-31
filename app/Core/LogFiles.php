<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** The monthly log files that app/bootstrap.php sets up. */
final readonly class LogFiles
{
    private const int KEPT_MONTHS = 3;

    public function __construct(private string $directory)
    {
    }

    /** Deletes files from before the last three months. The current month does not count. */
    public function clean(int $now): void
    {
        $oldest = new DateTimeImmutable("@{$now}")
            ->modify('first day of this month')
            ->modify('-' . self::KEPT_MONTHS . ' months')
            ->format('Y-m');
        foreach (is_dir($this->directory) ? scandir($this->directory) : [] as $name) {
            if (preg_match('/\Aapp-(\d{4}-\d{2})\.log\z/', $name, $matches) === 1 && $matches[1] < $oldest) {
                // Another try follows with the next run.
                @unlink("{$this->directory}/{$name}");
            }
        }
    }
}
