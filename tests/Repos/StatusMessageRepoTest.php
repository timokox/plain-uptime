<?php

declare(strict_types=1);

use App\Core\Db;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Status\StatusMessageForm;

$with = static fn (callable $test) => withMigratedDb(static function (Db $db) use ($test): void {
    $pages = new StatusPageRepo($db);
    foreach (['a', 'b'] as $slug) {
        $pages->create(['slug' => $slug, 'title' => $slug, 'locale' => 'en', 'timezone' => 'UTC', 'is_indexed' => 0, 'password_hash' => null, 'accent' => null, 'logo' => null], [], 1);
    }
    $test(new StatusMessageRepo($db), $pages, $db);
});

return [
    'a message is open until an update resolves it, and can be opened again' => fn () => $with(function (StatusMessageRepo $messages, StatusPageRepo $pages): void {
        $id = $messages->create(1, 'Mail', 'investigating', 'First', 100);
        assertSame([true, false], [$messages->hasOpen(1), $messages->hasOpen(2)]);
        $messages->addUpdate(1, $id, 'resolved', 'Done', 200);
        assertSame([false, 200], [$messages->hasOpen(1), $messages->find(1, $id)['resolved_at']]);
        $messages->addUpdate(1, $id, 'monitoring', 'Again', 300);
        assertSame([true, ['Again', 'Done', 'First']], [$messages->hasOpen(1), array_column($messages->find(1, $id)['updates'], 'body')]);
        assertSame([4, 1], [$pages->find(1)['revision'], $pages->find(2)['revision']], 'every change makes stored copies invalid');
    }),

    'open messages come first and old resolved ones are left out' => fn () => $with(function (StatusMessageRepo $messages): void {
        $messages->create(1, 'Open', 'investigating', 'x', 100);
        $messages->create(1, 'Old', 'resolved', 'x', 200);
        $messages->create(1, 'Recent', 'resolved', 'x', 300);
        $messages->create(2, 'Other page', 'investigating', 'x', 400);
        assertSame(['Open', 'Recent'], array_column($messages->ofPage(1, 250, 10), 'title'));
    }),

    'a message is only found and deleted through its own page' => fn () => $with(function (StatusMessageRepo $messages, StatusPageRepo $pages, Db $db): void {
        $id = $messages->create(1, 'Mail', 'investigating', 'x', 100);
        assertSame(null, $messages->find(2, $id));
        $messages->delete(2, $id);
        assertTrue($messages->find(1, $id) !== null);
        $messages->delete(1, $id);
        $messages->create(1, 'Mail', 'investigating', 'x', 100);
        $pages->delete(1);
        assertSame(0, $db->value('SELECT COUNT(*) FROM status_message_updates'));
    }),

    'messages need a title, a known stage and a text' => function (): void {
        $errors = static fn (array $post, bool $isNew = true): array => StatusMessageForm::validate($post, $isNew)['errors'];
        $good = ['title' => 'T', 'stage' => 'resolved', 'body' => "a\r\nb"];
        assertSame([], $errors($good));
        assertSame("a\nb", StatusMessageForm::validate($good, true)['input']['body']);
        assertSame(['title', 'stage', 'body'], array_keys($errors([])));
        assertSame(['stage', 'body'], array_keys($errors([], false)));
        assertSame([], $errors(['body' => str_repeat('ä', 3000)] + $good));
        assertSame('status_messages.error.body', $errors(['body' => str_repeat('ä', 3001)] + $good)['body']);
        assertSame('status_messages.error.body', $errors(['body' => "a\0b"] + $good)['body']);
        assertSame('status_messages.error.title', $errors(['title' => "a\nb"] + $good)['title']);
    },
];
