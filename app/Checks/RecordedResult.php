<?php

declare(strict_types=1);

namespace App\Checks;

final readonly class RecordedResult
{
    public function __construct(public int $checkId, public MonitorState $state)
    {
    }
}
