<?php

declare(strict_types=1);

namespace App\Checks;

/** A change that people want to hear about. */
final readonly class MonitorEvent
{
    public const string DOWN = 'monitor.down';
    public const string UP = 'monitor.up';

    public function __construct(
        public string $type,
        public int $monitorId,
        public int $incidentId,
        public int $occurredAt,
    ) {}
}
