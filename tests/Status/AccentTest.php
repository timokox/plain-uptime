<?php

declare(strict_types=1);

use App\Status\Accent;

return [
    'only plain colour codes are accepted' => function (): void {
        assertSame(['#0a6470', '#ffffff'], [Accent::parse('#0A6470'), Accent::parse('ffffff')]);
        foreach (['', '#fff', 'red', '#0a647g', '#0a6470;', "#0a6470\n", '#0a6470}body{'] as $input) {
            assertSame(null, Accent::parse($input), $input);
        }
    },

    'text on the colour can always be read' => function (): void {
        assertSame(['#ffffff', '#000000'], [Accent::textOn('#000080'), Accent::textOn('#ffff00')]);
        for ($grey = 0; $grey < 256; $grey++) {
            $value = $grey / 255;
            $luminance = $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            $contrast = Accent::textOn(sprintf('#%1$02x%1$02x%1$02x', $grey)) === '#ffffff' ? 1.05 / ($luminance + 0.05) : ($luminance + 0.05) / 0.05;
            assertTrue($contrast >= 4.5, (string) $grey);
        }
    },
];
