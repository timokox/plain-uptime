<?php

declare(strict_types=1);

/** Flattens nested texts to ['overview.title' => 'text']. */
$flatten = static function (array $texts, string $prefix = '') use (&$flatten): array {
    $flat = [];
    foreach ($texts as $key => $value) {
        $flat += is_array($value) ? $flatten($value, "$prefix$key.") : ["$prefix$key" => $value];
    }
    return $flat;
};

$load = static fn (string $locale): array => $flatten(require dirname(__DIR__) . "/lang/$locale.php");

return [
    'both languages have the same keys' => function () use ($load): void {
        $german = array_keys($load('de'));
        $english = array_keys($load('en'));
        assertSame([], array_values(array_diff($german, $english)), 'missing in en');
        assertSame([], array_values(array_diff($english, $german)), 'missing in de');
    },

    'every text is a non-empty string with the same placeholders' => function () use ($load): void {
        $placeholders = static function (string $text): array {
            preg_match_all('/:[a-z_]+/', $text, $matches);
            sort($matches[0]);
            return $matches[0];
        };
        $english = $load('en');
        foreach ($load('de') as $key => $text) {
            assertTrue(is_string($text) && trim($text) !== '', "empty text in de: $key");
            assertTrue(is_string($english[$key]) && trim($english[$key]) !== '', "empty text in en: $key");
            assertSame($placeholders($english[$key]), $placeholders($text), "placeholders differ: $key");
        }
    },
];
