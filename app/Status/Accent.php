<?php

declare(strict_types=1);

namespace App\Status;

/** The colour of a status page. It comes as a stylesheet of its own, because the CSP forbids inline styles. */
final class Accent
{
    /** @return string|null such as "#0a6470", null when the input is not a colour */
    public static function parse(string $input): ?string
    {
        return preg_match('/\A#?([0-9a-f]{6})\z/i', $input, $matches) === 1 ? '#' . strtolower($matches[1]) : null;
    }

    /** @param string $colour see parse() */
    public static function css(string $colour): string
    {
        $text = self::textOn($colour);

        return ":root{--color-bar:{$colour};--color-bar-text:{$text}}\n"
            . ".button,.button:hover{background:{$colour};color:{$text}}\n";
    }

    /** Black or white, whichever is easier to read. The contrast is always at least 4.5 to 1. */
    public static function textOn(string $colour): string
    {
        [$red, $green, $blue] = array_map(static function (string $part): float {
            $value = hexdec($part) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($colour, 1), 2));
        $luminance = 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;

        // Contrast as WCAG defines it: white against the colour, and the colour against black.
        return 1.05 / ($luminance + 0.05) >= ($luminance + 0.05) / 0.05 ? '#ffffff' : '#000000';
    }
}
