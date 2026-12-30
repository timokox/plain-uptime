<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\MonitorEvent;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Repos\OutboxRepo;

/** Turns events into messages for the outbox. Sends nothing itself, see Dispatcher. */
final readonly class Notifier
{
    public function __construct(
        private MonitorRepo $monitors,
        private IncidentRepo $incidents,
        private OutboxRepo $outbox,
    ) {}

    /** For MonitorLifecycle, which calls it inside its transaction. */
    public function notify(MonitorEvent $event): void
    {
        $monitor = $this->monitors->find($event->monitorId);
        $incident = $this->incidents->find($event->incidentId);
        if ($monitor === null || $incident === null) {
            return;
        }

        // A copy, because a delayed message has to describe the moment of the event.
        $this->outbox->add($event->monitorId, $event->incidentId, $event->type, [
            'occurred_at' => $event->occurredAt,
            'monitor' => ['id' => $monitor['id'], 'name' => $monitor['name'], 'target' => $monitor['target']],
            'incident' => [
                'id' => $incident['id'],
                'started_at' => $incident['started_at'],
                'ended_at' => $incident['ended_at'],
                'cause' => $incident['cause'],
                'detail' => $incident['detail'],
            ],
        ], $event->occurredAt);
    }
}
