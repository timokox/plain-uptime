<?php

declare(strict_types=1);

use App\Status\Badge;
use App\Status\Health;

return [
    'every state gives a valid picture in both languages' => function (): void {
        foreach (['de', 'en'] as $locale) {
            foreach (Health::cases() as $health) {
                $svg = inLanguage($locale, 'UTC', static fn (): string => Badge::svg($health));
                $document = new DOMDocument();
                assertTrue($document->loadXML($svg), $health->value);
                $text = inLanguage($locale, 'UTC', static fn (): string => t("status.badge.{$health->value}"));
                assertSame("Status: {$text}", $document->documentElement->getAttribute('aria-label'));
            }
        }
    },
];
