<?php

declare(strict_types=1);

use App\Core\Config;

return [
    'local time follows the time zone and language' => function (): void {
        assertSame('01.07.2026, 10:00', formatTime(1_782_900_000));
        Config::set('timezone', 'Europe/Berlin');
        Config::set('locale', 'en');
        assertSame('1 Jul 2026, 12:00', formatTime(1_782_900_000));
    },

    'a duration has at most two units and no empty ones' => function (): void {
        Config::set('locale', 'en');
        $expected = [
            0 => '0 s', 59 => '59 s', 60 => '1 min', 61 => '1 min 1 s', 3599 => '59 min 59 s', 3600 => '1 h',
            3659 => '1 h', 7500 => '2 h 5 min', 86_400 => '1 day', 90_060 => '1 day 1 h', 864_000 => '10 days',
        ];
        assertSame($expected, array_combine(array_keys($expected), array_map(formatDuration(...), array_keys($expected))));
    },

    'e escapes HTML, quotes and invalid UTF-8' => function (): void {
        assertSame('&lt;a href=&quot;x&quot;&gt;&#039;&amp;', e('<a href="x">\'&'));
        assertSame("\u{FFFD}", e("\xff"));
        assertSame('', e(null));
        assertSame('42', e(42));
    },

    't returns the text of the configured locale' => function (): void {
        Config::set('locale', 'de');
        assertSame('Übersicht', t('overview.title'));
        Config::set('locale', 'en');
        assertSame('Overview', t('overview.title'));
    },

    't falls back to English for an unknown or unsafe locale' => function (): void {
        foreach (['xx', '../lang/de', ''] as $locale) {
            Config::set('locale', $locale);
            assertSame('Overview', t('overview.title'));
        }
    },

    't returns the key when there is no text' => function (): void {
        assertSame('nothing.here', t('nothing.here'));
        assertSame('overview', t('overview'));
        assertSame('overview.title.deeper', t('overview.title.deeper'));
    },

    't replaces the longest placeholder first and leaves inserted values alone' => function (): void {
        assertSame('B A', t(':names :name', ['name' => 'A', 'names' => 'B']));
        assertSame(':b x', t(':a :b', ['a' => ':b', 'b' => 'x']));
        assertSame('3', t(':count', ['count' => 3]));
    },

    'url without pretty URLs uses the r parameter' => function (): void {
        Config::set('pretty_urls', false);
        Config::set('base_path', '/sub');
        assertSame('/sub/', url());
        assertSame('/sub/?page=2', url('/', ['page' => 2]));
        assertSame('/sub/index.php?r=/monitors/7', url('/monitors/7'));
        assertSame('/sub/index.php?r=/monitors&page=2&q=a+b', url('monitors', ['page' => 2, 'q' => 'a b']));
        assertSame('/sub/index.php?r=/a%26b%20c', url('/a&b c'));
    },

    'url with pretty URLs uses the path' => function (): void {
        Config::set('pretty_urls', true);
        Config::set('base_path', '');
        assertSame('/', url('/'));
        assertSame('/monitors/7?page=2', url('/monitors/7', ['page' => 2]));
        Config::set('base_path', '/sub');
        assertSame('/sub/monitors', url('/monitors'));
    },

    'asset appends the version' => function (): void {
        Config::set('base_path', '/sub');
        Config::set('version', '1.2.3');
        assertSame('/sub/assets/css/base.css?v=1.2.3', asset('css/base.css'));
    },

    'encodePath keeps slashes only' => function (): void {
        assertSame('/my%20site/a%3Fb', encodePath('/my site/a?b'));
    },

    'file sizes are short' => function (): void {
        Config::set('locale', 'de');
        assertSame('0 KB', formatBytes(0));
        assertSame('999 KB', formatBytes(999_400));
        assertSame('56,3 MB', formatBytes(56_300_000));
    },
];
