<?php

declare(strict_types=1);

use App\Core\Config;

/** Escapes a value for HTML text and attributes. */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Translates a key such as "home.title". The result is not escaped.
 *
 * @param array<string, string|int|float> $params values for :name placeholders
 */
function t(string $key, array $params = []): string
{
    $locale = Config::get('locale');
    $text = translation($locale, $key);

    if ($text === null) {
        if (Config::get('debug')) {
            error_log("Missing translation '$key' for locale '$locale'");
        }
        $text = translation('en', $key) ?? $key;
    }

    $replacements = [];
    foreach ($params as $name => $value) {
        $replacements[':' . $name] = (string) $value;
    }

    // strtr() tries the longest placeholder first and never replaces inside inserted values.
    return strtr($text, $replacements);
}

/** Looks up a key in one language file, null if the file or the key does not exist. */
function translation(string $locale, string $key): ?string
{
    static $languages = [];

    if (!isset($languages[$locale])) {
        $file = dirname(__DIR__) . '/lang/' . $locale . '.php';
        $isValid = preg_match('/\A[a-z]{2}\z/', $locale) === 1 && is_file($file);
        $languages[$locale] = $isValid ? require $file : [];
    }

    $value = $languages[$locale];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !isset($value[$part])) {
            return null;
        }
        $value = $value[$part];
    }

    return is_string($value) ? $value : null;
}

/** Date and time in the language and time zone of the user. */
function formatTime(int $timestamp): string
{
    return (new DateTimeImmutable("@{$timestamp}"))
        ->setTimezone(new DateTimeZone(Config::get('timezone')))
        ->format(t('format.date_time'));
}

/** Length of time in its two largest units, such as "2 h 5 min". */
function formatDuration(int $seconds): string
{
    $days = intdiv($seconds, 86_400);
    $parts = [
        [$days, $days === 1 ? 'format.day_one' : 'format.day_other'],
        [intdiv($seconds, 3600) % 24, 'format.hours'],
        [intdiv($seconds, 60) % 60, 'format.minutes'],
        [$seconds % 60, 'format.seconds'],
    ];
    $first = array_find_key($parts, static fn (array $part): bool => $part[0] > 0) ?? array_key_last($parts);
    $texts = [];
    foreach (array_slice($parts, $first, 2) as $index => [$count, $key]) {
        if ($index === 0 || $count > 0) {
            $texts[] = t($key, ['count' => $count]);
        }
    }

    return implode(' ', $texts);
}

/** Number with the decimal separator of the current language. */
function formatNumber(float $number, int $decimals): string
{
    return number_format($number, $decimals, t('format.decimal_separator'), '');
}

/** Encodes a path for use in an address, but keeps the slashes. */
function encodePath(string $path): string
{
    return str_replace('%2F', '/', rawurlencode($path));
}

/**
 * Builds an internal address from an unencoded path. The result is not HTML-escaped.
 *
 * @param array<string, mixed> $query
 */
function url(string $path = '/', array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    $encodedPath = encodePath($path);
    $queryString = http_build_query($query);
    $basePath = Config::get('base_path');

    if ($path === '/' || Config::get('pretty_urls')) {
        return $basePath . $encodedPath . ($queryString === '' ? '' : '?' . $queryString);
    }

    return $basePath . '/index.php?r=' . $encodedPath . ($queryString === '' ? '' : '&' . $queryString);
}

/** Answers with a redirect to an address made by url(). For use as the return value of a controller. */
function redirect(string $url): string
{
    header('Location: ' . $url, true, 303);

    return '';
}

/** The version parameter makes browsers reload assets after an update. */
function asset(string $file): string
{
    return Config::get('base_path') . '/assets/' . ltrim($file, '/') . '?v=' . rawurlencode(Config::get('version'));
}
