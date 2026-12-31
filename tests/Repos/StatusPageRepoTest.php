<?php

declare(strict_types=1);

use App\Core\Db;
use App\Repos\IncidentRepo;
use App\Repos\StatusPageRepo;

$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test): void {
    foreach (['a', 'b', 'c'] as $name) {
        $db->insert('monitors', ['name' => "secret-{$name}", 'type' => 'http', 'target' => "https://secret-{$name}.example", 'next_check_at' => 1, 'created_at' => 1]);
    }
    $test(new StatusPageRepo($db), $db);
});
$values = ['slug' => 'shop', 'title' => 'Shop', 'locale' => 'en', 'timezone' => 'UTC', 'is_indexed' => 0, 'password_hash' => null, 'accent' => null, 'logo' => null];

return [
    'a page keeps its order and its public names' => fn () => $with(function (StatusPageRepo $pages) use ($values): void {
        $id = $pages->create($values, [3 => 'Website', 1 => 'Mail'], 5);
        assertSame([['id' => 3, 'name' => 'Website', 'state' => 'pending'], ['id' => 1, 'name' => 'Mail', 'state' => 'pending']], $pages->monitors($id));
        assertSame(2, $pages->all()[0]['monitor_count']);

        assertTrue($pages->update($id, ['title' => 'New'] + $values, [2 => 'API']));
        assertSame(['API'], array_column($pages->monitors($id), 'name'));
        assertSame(['New', 2], [$pages->find($id)['title'], $pages->findBySlug('shop')['revision']]);
    }),

    'a slug belongs to one page only' => fn () => $with(function (StatusPageRepo $pages) use ($values): void {
        $first = $pages->create($values, [], 5);
        assertSame(null, $pages->create($values, [], 5));
        $second = $pages->create(['slug' => 'blog'] + $values, [1 => 'Blog'], 5);
        assertSame(false, $pages->update($second, $values, []));
        assertSame(['Blog'], array_column($pages->monitors($second), 'name'), 'nothing has changed');
        assertTrue($pages->update($first, $values, []), 'a page may keep its own slug');
    }),

    'outages are those of the page and the period' => fn () => $with(function (StatusPageRepo $pages, Db $db) use ($values): void {
        $incidents = new IncidentRepo($db);
        foreach ([[1, 100, 200], [1, 300, 500], [2, 350, 400], [3, 400, 600], [1, 700, null]] as [$monitor, $start, $end]) {
            $incidents->open($monitor, $start, 'timeout', 'secret detail');
            if ($end !== null) {
                $incidents->endOpen($monitor, $end, IncidentRepo::END_RECOVERED);
            }
        }
        $id = $pages->create($values, [1 => 'Mail', 3 => 'Website'], 5);
        assertSame(
            [['Mail', 700, null, 300], ['Website', 400, 600, 200], ['Mail', 300, 500, 200]],
            array_map(array_values(...), $pages->incidents($id, 300, 1_000, 10)),
        );
        assertSame(1, count($pages->incidents($id, 300, 1_000, 1)));
    }),

    'monitors and pages take their entries with them' => fn () => $with(function (StatusPageRepo $pages, Db $db) use ($values): void {
        $id = $pages->create($values, [1 => 'Mail', 3 => 'Website'], 5);
        $db->run('DELETE FROM monitors WHERE id = 1');
        assertSame(['Website'], array_column($pages->monitors($id), 'name'));
        $pages->delete($id);
        assertSame(0, $db->value('SELECT COUNT(*) FROM status_page_monitors'));
        assertSame(2, $db->value('SELECT COUNT(*) FROM monitors'));
    }),
];
