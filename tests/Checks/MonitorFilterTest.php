<?php

declare(strict_types=1);

use App\Checks\MonitorFilter;

$monitors = [
    ['name' => 'Shop', 'target' => 'https://shop.example.org/', 'state' => 'up', 'group_name' => 'Kunden'],
    ['name' => 'Blog', 'target' => 'https://example.org/blog', 'state' => 'down', 'group_name' => 'Kunden'],
    ['name' => 'Übung', 'target' => 'https://example.net/', 'state' => 'down', 'group_name' => ''],
];
$maintained = [['name' => 'Wiki', 'target' => 'x', 'state' => 'maintenance', 'group_name' => ''], ...$monitors];
$names = static fn (array $query): array => array_column(MonitorFilter::fromQuery($query)->apply($monitors), 'name');

return [
    'state, group and search work alone and together' => function () use ($names): void {
        assertSame(['Shop', 'Blog', 'Übung'], $names([]));
        assertSame(['Blog', 'Übung'], $names(['state' => 'down']));
        assertSame(['Shop', 'Blog'], $names(['group' => 'Kunden']));
        assertSame(['Übung'], $names(['q' => ' üBUNG ']));
        assertSame(['Shop', 'Blog'], $names(['q' => 'example.ORG']));
        assertSame(['Blog'], $names(['state' => 'down', 'group' => 'Kunden', 'q' => 'blog']));
        assertSame([], $names(['group' => 'nobody']));
    },

    'maintenance is a state to choose' => function () use ($maintained): void {
        assertSame(['Wiki'], array_column(MonitorFilter::fromQuery(['state' => 'maintenance'])->apply($maintained), 'name'));
    },

    'values that make no sense are ignored' => function () use ($names): void {
        assertSame(3, count($names(['state' => 'broken', 'group' => ['x'], 'q' => "\xff"])));
        assertSame(100, mb_strlen(MonitorFilter::fromQuery(['q' => str_repeat('ü', 500)])->search));
    },

    'the address keeps the other values' => function (): void {
        $filter = MonitorFilter::fromQuery(['state' => 'down', 'q' => 'a', 'r' => '/']);
        assertSame(['q' => 'a'], $filter->query(['state' => '']));
        assertSame(['state' => 'up', 'q' => 'a'], $filter->query(['state' => 'up']));
    },
];
