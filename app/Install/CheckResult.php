<?php

declare(strict_types=1);

namespace App\Install;

final readonly class CheckResult
{
    /**
     * @param string $name part of the translation keys install.check.<name>.*
     * @param string $textKey what was found and what to do, also below install.check.<name>
     * @param array<string, string> $params values for the placeholders in the text
     */
    public function __construct(
        public string $name,
        public CheckStatus $status,
        public string $textKey,
        public array $params = [],
    ) {}
}
