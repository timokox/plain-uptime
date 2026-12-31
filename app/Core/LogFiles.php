<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** The monthly log files that app/bootstrap.php sets up. */
final readonly class LogFiles
{
    private const int KEPT_MONTHS = 3;
    /** Enough for the end of a file, however large it has become. */
    private const int READ_BYTES = 65_536;

    public function __construct(private string $directory)
    {
    }

    /** @return array{name: string, lines: list<string>}|null the end of the newest file, null without any entry */
    public function latest(int $maxLines): ?array
    {
        $names = $this->names();
        $name = $names === [] ? null : max($names);
        $file = $name === null ? false : @fopen("{$this->directory}/{$name}", 'rb');
        if ($file === false) {
            return null;
        }
        $size = fstat($file)['size'];
        fseek($file, max(0, $size - self::READ_BYTES));
        $text = (string) stream_get_contents($file);
        fclose($file);

        $lines = explode("\n", rtrim($text));
        // The first line has probably lost its beginning.
        $lines = array_slice($lines, $size > self::READ_BYTES && count($lines) > 1 ? 1 : 0);

        return trim($text) === '' ? null : ['name' => $name, 'lines' => array_slice($lines, -$maxLines)];
    }

    /** Deletes files from before the last three months. The current month does not count. */
    public function clean(int $now): void
    {
        $oldest = new DateTimeImmutable("@{$now}")
            ->modify('first day of this month')
            ->modify('-' . self::KEPT_MONTHS . ' months')
            ->format('Y-m');
        foreach ($this->names() as $name) {
            if ($name < "app-{$oldest}.log") {
                // Another try follows with the next run.
                @unlink("{$this->directory}/{$name}");
            }
        }
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_values(preg_grep(
            '/\Aapp-\d{4}-\d{2}\.log\z/',
            is_dir($this->directory) ? scandir($this->directory) : [],
        ));
    }
}
