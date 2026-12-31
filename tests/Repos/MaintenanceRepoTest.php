<?php

declare(strict_types=1);

use App\Core\Db;
use App\Maintenance\Maintenance;
use App\Repos\MaintenanceRepo;

$once = static fn (int $start, int $end, string $name = 'Work'): array => [
    'name' => $name, 'repetition' => 'once', 'timezone' => 'UTC', 'starts_at' => $start, 'ends_at' => $end,
    'start_minute' => null, 'duration_minutes' => null, 'weekdays' => [], 'month_day' => null, 'is_announced' => 1,
];
/** Calls $test with monitors 1 (group A), 2 (group B) and 3 (no group). */
$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test): void {
    foreach (['A', 'B', ''] as $group) {
        $db->insert('monitors', ['name' => 'M', 'group_name' => $group, 'type' => 'http', 'target' => 'x', 'next_check_at' => 1, 'created_at' => 1]);
    }
    $test(new MaintenanceRepo($db), $db);
});

return [
    'a window comes back as it was stored' => fn () => $with(function (MaintenanceRepo $windows) use ($once): void {
        $values = [
            ...$once(0, 0), 'repetition' => 'weekly', 'starts_at' => null, 'ends_at' => null, 'start_minute' => 90,
            'duration_minutes' => 60, 'weekdays' => [1, 7], 'is_announced' => 0,
        ];
        $id = $windows->create($values, [3, 1], ['B'], 5);
        assertSame(['id' => $id, ...$values, 'monitors' => [1, 3], 'groups' => ['B']], $windows->find($id));
        $windows->update($id, $once(1, 2, 'Other'), [2], []);
        assertSame(['id' => $id, ...$once(1, 2, 'Other'), 'monitors' => [2], 'groups' => []], $windows->find($id));
        $windows->delete($id);
        assertSame([null, []], [$windows->find($id), $windows->ofMonitor(2)]);
    }),

    'every change makes stored copies of status pages invalid' => fn () => $with(function (MaintenanceRepo $windows, Db $db) use ($once): void {
        $db->insert('status_pages', ['slug' => 's', 'title' => 'S', 'locale' => 'en', 'timezone' => 'UTC', 'created_at' => 1]);
        $revision = static fn (): int => $db->value('SELECT revision FROM status_pages');
        $before = $revision();
        $id = $windows->create($once(1, 2), [1], [], 1);
        $created = $revision();
        $windows->update($id, $once(1, 3), [1], []);
        $updated = $revision();
        $windows->delete($id);
        assertSame([1, 2, 3], [$created - $before, $updated - $before, $revision() - $before]);
    }),

    'groups count as they are at the moment' => fn () => $with(function (MaintenanceRepo $windows, Db $db) use ($once): void {
        $id = $windows->create($once(1, 2), [1], ['A', 'B'], 1);
        $ids = static fn (int $monitor): array => array_column($windows->ofMonitor($monitor), 'id');
        assertSame([[$id], [$id], [], 2], [$ids(1), $ids(2), $ids(3), $windows->all()[0]['monitor_count']]);
        $db->run("UPDATE monitors SET group_name = 'C' WHERE id = 2");
        $db->run("UPDATE monitors SET group_name = 'A' WHERE id = 3");
        assertSame([[], [$id], 2], [$ids(2), $ids(3), $windows->all()[0]['monitor_count']]);
        $db->run('DELETE FROM monitors');
        assertSame([0, []], [$windows->all()[0]['monitor_count'], $windows->find($id)['monitors']]);
    }),

    'windows that overlap or follow at once count as one' => fn () => $with(function (MaintenanceRepo $windows) use ($once): void {
        $windows->create($once(100, 200), [1], [], 1);
        $windows->create($once(150, 300), [], ['A'], 1);
        $windows->create($once(300, 400), [1], [], 1);
        $windows->create($once(401, 500), [1], [], 1);
        $maintenance = new Maintenance($windows);
        assertSame([null, 400, 400, null, 500, null], array_map(
            static fn (int $at): ?int => $maintenance->endOf(1, $at, $at),
            [99, 100, 399, 400, 401, 500],
        ));
        assertSame([[], [1 => 400], [1 => 400], [], [1 => 500], []], array_map($maintenance->current(...), [99, 100, 399, 400, 401, 500]));
        assertSame([500, null], [$maintenance->endOf(1, 50, 450), $maintenance->endOf(2, 100, 200)]);
    }),

    'every monitor gets its own end' => fn () => $with(function (MaintenanceRepo $windows) use ($once): void {
        $windows->create($once(100, 200), [1, 2, 3], [], 1);
        $windows->create($once(150, 300), [2], ['B'], 1);
        $windows->create($once(400, 500), [3], [], 1);
        assertSame([1 => 200, 2 => 300, 3 => 200], new Maintenance($windows)->current(160));
        assertSame([2 => 300], new Maintenance($windows)->current(250));
    }),

    'outages and paused monitors stay what they are' => function (): void {
        $shown = static fn (?int $end): array => array_map(
            static fn (string $state): string => Maintenance::shownState($state, $end),
            ['up', 'pending', 'down', 'paused'],
        );
        assertSame(['maintenance', 'maintenance', 'down', 'paused'], $shown(5));
        assertSame(['up', 'pending', 'down', 'paused'], $shown(null));
    },

    'maintenance without a gap comes to an end' => fn () => $with(function (MaintenanceRepo $windows) use ($once): void {
        $windows->create([...$once(0, 0), 'repetition' => 'daily', 'start_minute' => 0, 'duration_minutes' => 1440], [1], [], 1);
        assertTrue(new Maintenance($windows)->endOf(1, 1_000_000, 1_000_000) > 1_000_000);
    }),
];
