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
        $payload = $this->payload($event);
        if ($payload !== null) {
            $this->outbox->add($event->monitorId, $event->incidentId, $event->type, $payload, $event->occurredAt);
        }
    }

    /** Adds what is due while outages go on. For the cron job, after the checks. */
    public function remind(int $now): void
    {
        $this->outbox->deleteOutdatedReminders();
        foreach ($this->incidents->withReminder($now) as $incident) {
            // Counted in minutes and not in reminders, so that numbers stay unique when the interval changes.
            $seconds = $incident['reminder_seconds'];
            $dueAfter = intdiv($now - $incident['started_at'], $seconds) * $seconds;
            $payload = $this->payload(
                new MonitorEvent(MonitorEvent::REMINDER, $incident['monitor_id'], $incident['id'], $now),
            );
            if ($payload !== null) {
                $this->outbox->addReminder(
                    $incident['monitor_id'],
                    $incident['id'],
                    $payload,
                    $now,
                    intdiv($dueAfter, 60),
                    $incident['started_at'] + $dueAfter,
                );
            }
        }
    }

    /**
     * A copy, because a delayed message has to describe the moment of the event.
     *
     * @return array<string, mixed>|null null when the monitor was deleted
     */
    private function payload(MonitorEvent $event): ?array
    {
        $monitor = $this->monitors->find($event->monitorId);
        $incident = $this->incidents->find($event->incidentId);
        if ($monitor === null || $incident === null) {
            return null;
        }

        return [
            'occurred_at' => $event->occurredAt,
            'monitor' => ['id' => $monitor['id'], 'name' => $monitor['name'], 'target' => $monitor['target']],
            'incident' => [
                'id' => $incident['id'],
                'started_at' => $incident['started_at'],
                'ended_at' => $incident['ended_at'],
                'cause' => $incident['cause'],
                'detail' => $incident['detail'],
            ],
        ];
    }
}
