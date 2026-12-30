<?php

declare(strict_types=1);

namespace App\Checks;

final readonly class RunSummary
{
    public function __construct(
        public int $checked,
        /** Due monitors that no longer fitted into the time budget. The next run starts with them. */
        public int $remaining,
    ) {}
}
