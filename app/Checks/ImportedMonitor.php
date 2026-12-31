<?php

declare(strict_types=1);

namespace App\Checks;

/** One monitor of an import file, after validation. */
final readonly class ImportedMonitor
{
    /**
     * @param array<string, string> $errors field in the file => translation key
     * @param array<string, mixed> $values for MonitorRepo, only usable without errors
     * @param bool $isKnown the same monitor exists already
     * @param bool $isWithoutCredentials the exported one had a login or headers, which are not in the file
     */
    public function __construct(
        public string $type,
        public string $name,
        public string $target,
        public array $errors,
        public array $values = [],
        public bool $isKnown = false,
        public bool $isPaused = false,
        public bool $isWithoutCredentials = false,
    ) {}

    public function isNew(): bool
    {
        return $this->errors === [] && !$this->isKnown;
    }
}
