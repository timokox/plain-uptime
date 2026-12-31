<?php

declare(strict_types=1);

namespace App\Status;

/** Small picture with the overall state, to be embedded in other websites. */
final class Badge
{
    /** White text on each of them has a contrast of at least 4.5 to 1. */
    private const array COLOURS = ['up' => '#17663f', 'partial' => '#8a5300', 'down' => '#b32a18', 'maintenance' => '#34508f', 'unknown' => '#52666c'];
    private const int CHARACTER_WIDTH = 7;
    private const int PADDING = 8;

    public static function svg(Health $health): string
    {
        $label = t('status.badge.label');
        $text = t("status.badge.{$health->value}");
        // The server does not know the font, so textLength makes the text fit.
        $labelLength = mb_strlen($label) * self::CHARACTER_WIDTH;
        $textLength = mb_strlen($text) * self::CHARACTER_WIDTH;
        $left = $labelLength + 2 * self::PADDING;
        $right = $textLength + 2 * self::PADDING;
        $width = $left + $right;
        $textStart = $left + self::PADDING;
        $colour = self::COLOURS[$health->value];
        [$start, $label, $text] = [self::PADDING, e($label), e($text)];

        return <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="22" viewBox="0 0 {$width} 22" role="img" aria-label="{$label}: {$text}">
            <title>{$label}: {$text}</title>
            <rect width="{$width}" height="22" rx="4" fill="#2b3a3f"/>
            <path d="M{$left} 0h{$right}v22h-{$right}z" fill="{$colour}"/>
            <g fill="#fff" font-family="Verdana,DejaVu Sans,sans-serif" font-size="12">
            <text x="{$start}" y="15.5" textLength="{$labelLength}" lengthAdjust="spacingAndGlyphs">{$label}</text>
            <text x="{$textStart}" y="15.5" textLength="{$textLength}" lengthAdjust="spacingAndGlyphs">{$text}</text>
            </g>
            </svg>

            SVG;
    }
}
