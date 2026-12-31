<?php

declare(strict_types=1);

use App\Core\QrCode;

return [
    'draws the same code that a separate reader has decoded' => function (): void {
        assertSame(
            'a3b4dd687a3c069a7e0b44a9912bcaaa443038572845bd6ac144f64b7573225f',
            hash('sha256', QrCode::path(str_repeat('A1', 30))),
        );
    },

    'has one size and refuses longer texts' => function (): void {
        $modules = QrCode::modules(str_repeat('ä', 67));
        assertSame([41, 41], [count($modules), count($modules[0])]);
        assertThrows(LengthException::class, fn () => QrCode::path(str_repeat('a', 135)));
    },
];
