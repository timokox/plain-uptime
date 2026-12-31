<?php

declare(strict_types=1);

use App\Status\StatusPageForm;

$post = [
    'title' => ' Shop ', 'slug' => 'my-shop', 'locale' => 'de', 'timezone' => 'Europe/Berlin', 'is_indexed' => '1',
    'monitors' => [
        1 => ['is_shown' => '1', 'name' => 'Mail', 'position' => '10'],
        2 => ['is_shown' => '1', 'name' => ' Website ', 'position' => '2'],
        3 => ['is_shown' => '1', 'name' => 'Last', 'position' => ''],
        4 => ['name' => '', 'position' => '1'],
        9 => ['is_shown' => '1', 'name' => 'Deleted meanwhile'],
    ],
];
$errors = static fn (array $changes): array => StatusPageForm::validate($changes + $post, [1, 2, 3, 4])['errors'];

return [
    'shown monitors come in the chosen order' => function () use ($post): void {
        $result = StatusPageForm::validate($post, [1, 2, 3, 4]);
        assertSame([], $result['errors']);
        assertSame([2 => 'Website', 1 => 'Mail', 3 => 'Last'], $result['names']);
        assertSame(['Shop', true, false], [$result['input']['title'], $result['input']['is_indexed'], $result['input']['monitors'][4]['is_shown']]);
    },

    'only simple slugs are allowed' => function () use ($errors): void {
        foreach (['a', '1', 'a-b', str_repeat('a', 60)] as $slug) {
            assertSame([], $errors(['slug' => $slug]), $slug);
        }
        foreach (['', 'A', 'a b', 'a/b', '-a', 'a-', 'ä', "a\nb", '../a', str_repeat('a', 61)] as $slug) {
            assertSame(['slug' => 'status_pages.error.slug'], $errors(['slug' => $slug]), $slug);
        }
    },

    'a missing public name is an error and never replaced' => function () use ($errors): void {
        assertSame(['monitor_1' => 'status_pages.error.public_name'], $errors(['monitors' => [1 => ['is_shown' => '1', 'name' => ' ']]]));
        assertSame(['monitor_1' => 'monitors.error.name'], $errors(['monitors' => [1 => ['is_shown' => '1', 'name' => "a\nb"]]]));
    },

    'broken input gives errors instead of failures' => function (): void {
        $result = StatusPageForm::validate(['title' => [], 'slug' => [], 'monitors' => [1 => 'x']], [1]);
        assertSame(['title', 'slug', 'locale', 'timezone', 'monitors'], array_keys($result['errors']));
        assertSame('status_pages.error.monitors', StatusPageForm::validate([], [])['errors']['monitors']);
    },

    'password and colour are optional, and the password never comes back' => function () use ($post, $errors): void {
        assertSame([], $errors(['password' => '', 'accent' => '']));
        assertSame(['password' => 'status_pages.error.password_short'], $errors(['password' => '1234567']));
        assertSame(['accent' => 'status_pages.error.accent'], $errors(['accent' => 'red']));
        $result = StatusPageForm::validate(['password' => 'visitor-secret', 'accent' => '0A6470'] + $post, [1, 2, 3, 4]);
        assertSame(['visitor-secret', '#0a6470'], [$result['password'], $result['input']['accent']]);
        assertTrue(!str_contains(json_encode($result['input'], JSON_THROW_ON_ERROR), 'visitor-secret'));
    },
];
