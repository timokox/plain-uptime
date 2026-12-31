<?php

declare(strict_types=1);

// Finds texts that the code asks for but nobody wrote, texts that nobody asks for, and words outside lang/.

/** @return array<string, string> file => content */
$sources = static function (string ...$directories): array {
    $root = dirname(__DIR__, 2);
    $files = [];
    foreach ($directories as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$directory", FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
    }

    return $files;
};

/** @return list<string> such as "overview.title" */
$allKeys = static function () : array {
    $flatten = static function (array $texts, string $prefix = '') use (&$flatten): array {
        $keys = [];
        foreach ($texts as $key => $value) {
            array_push($keys, ...(is_array($value) ? $flatten($value, "$prefix$key.") : ["$prefix$key"]));
        }
        return $keys;
    };

    return $flatten(require dirname(__DIR__, 2) . '/lang/en.php');
};

/**
 * The strings in a file. "*" stands for every inserted value and for what is joined with a dot.
 *
 * @return list<string>
 */
$strings = static function (string $code): array {
    $found = [];
    $current = null;
    $depth = 0;
    foreach (PhpToken::tokenize($code) as $token) {
        if ($token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
            continue;
        }
        $isQuote = $token->is(ord('"'));
        if ($current !== null && $isQuote && $depth === 0) {
            $found[] = $current;
            $current = null;
        } elseif ($current !== null) {
            $depth += (int) $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) - (int) ($token->text === '}' && $depth > 0);
            $current .= $token->is(T_ENCAPSED_AND_WHITESPACE) && $depth === 0 ? $token->text : '*';
        } elseif ($isQuote) {
            $current = '';
        } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
            $text = substr($token->text, 1, -1);
            // 'notify.' . $event
            $found[] = str_ends_with($text, '.') ? "$text*" : $text;
        }
    }

    return array_map(static fn (string $text): string => (string) preg_replace('/\*+/', '*', $text), $found);
};

/** Error pages name only the area of their title and text. */
$toPattern = static fn (string $text): string =>
    '/\A' . str_replace('\*', '[a-zA-Z0-9_.]+', preg_quote($text, '/')) . '(?:\.title|\.text)?\z/';

/** Visible words of a template: text between tags and the attributes that are shown or read out. */
$fixedTexts = static function (string $template): array {
    $html = '';
    foreach (PhpToken::tokenize($template) as $token) {
        $html .= $token->is(T_INLINE_HTML) ? $token->text : ($token->is([T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO]) ? "\u{1}" : '');
    }
    $html = (string) preg_replace('~<(style|script)\b.*?</\1>|<!--.*?-->|<!DOCTYPE[^>]*>~is', '', $html);
    preg_match_all('/\s(?:title|alt|placeholder|aria-label|aria-description)="([^"]*)"/i', $html, $attributes);
    $texts = [...$attributes[1], ...preg_split('/<[^>]*>|\x{1}/u', $html)];

    return array_values(array_filter(
        array_map(static fn (string $text): string => trim(html_entity_decode($text)), $texts),
        // Paths such as "/status/" are the same in every language.
        static fn (string $text): bool => preg_match('/\p{L}/u', $text) === 1 && !str_starts_with($text, '/'),
    ));
};

/** Looks like a key, but names what a value was encrypted for. */
const NO_KEYS = ['mail.settings'];

return [
    'every text the code names exists' => function () use ($sources, $allKeys, $strings, $toPattern): void {
        $keys = $allKeys();
        $areas = array_unique(array_map(static fn (string $key): string => explode('.', $key)[0], $keys));
        $missing = [];
        foreach ($sources('app', 'templates', 'public') as $file => $code) {
            foreach ($strings($code) as $text) {
                $isKey = preg_match('/\A[a-z_]+(?:\.[a-zA-Z0-9_*]+)+\z/', $text) === 1
                    && in_array(explode('.', $text)[0], $areas, true)
                    && !in_array($text, NO_KEYS, true);
                if ($isKey && preg_grep($toPattern($text), $keys) === []) {
                    $missing[] = "$file: $text";
                }
            }
        }
        assertSame([], $missing);
    },

    'every text is used' => function () use ($sources, $allKeys, $strings, $toPattern): void {
        $unused = $allKeys();
        foreach ($sources('app', 'templates', 'public') as $code) {
            foreach ($strings($code) as $text) {
                // A pattern without a fixed area would match everything.
                if (preg_match('/\A[a-z_]+\./', $text) === 1) {
                    $unused = preg_grep($toPattern($text), $unused, PREG_GREP_INVERT);
                }
            }
        }
        assertSame([], array_values($unused));
    },

    'templates contain no fixed words' => function () use ($sources, $fixedTexts): void {
        $found = [];
        foreach ($sources('templates') as $file => $code) {
            foreach ($fixedTexts($code) as $text) {
                $found[] = "$file: $text";
            }
        }
        assertSame([], $found);
    },

    'the search itself finds words, keys and gaps' => function () use ($strings, $toPattern, $fixedTexts): void {
        assertSame(['a.b', 'a.*.c', 'a.*', 'x*'], $strings('<?php f(\'a.b\', "a.{$x->y[\'z\']}.c", \'a.\' . $b, "x$y");'));
        assertTrue(preg_match($toPattern('a.*.c'), 'a.b.c') === 1);
        assertTrue(preg_match($toPattern('a.b'), 'a.bc') === 0);
        assertSame(['Send', 'Hello', 'you'], $fixedTexts('<p title="Send" class="big">Hello <?= e($name) ?> you</p>'));
        assertSame([], $fixedTexts('<p title="<?= e($a) ?>"><?php if ($b): ?>–<?php endif; ?></p>'));
    },
];
