<?php

declare(strict_types=1);

namespace App\Checks;

/** A change that people want to hear about. */
final readonly class MonitorEvent
{
    public const string DOWN = 'monitor.down';
    public const string UP = 'monitor.up';
    /** The outage goes on. */
    public const string REMINDER = 'monitor.reminder';
    /** The certificate ends soon. This is no outage. */
    public const string EXPIRING = 'monitor.expiring';

    public function __construct(
        public string $type,
        public int $monitorId,
        /** Null when the event is not about an outage. */
        public ?int $incidentId,
        public int $occurredAt,
    ) {}
}
