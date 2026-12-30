<?php

declare(strict_types=1);

use App\Checks\StatusCodes;
use App\Checks\TimeBudget;

return [
    'lists are brought into one form' => function (): void {
        assertSame('200-299, 401', StatusCodes::normalise(' 200 - 299,401 '));
        assertSame('204', StatusCodes::normalise('204'));
    },

    'invalid lists are refused' => function (): void {
        foreach (['', ',', '200,', '99', '600', '100', '2000', '300-200', '200-', 'abc', '200;201', "200\n201"] as $list) {
            assertSame(null, StatusCodes::normalise($list), $list);
        }
    },

    'ranges include both ends' => function (): void {
        foreach ([199 => false, 200 => true, 299 => true, 300 => false, 401 => true, 402 => false] as $code => $expected) {
            assertSame($expected, StatusCodes::contains('200-299, 401', $code), (string) $code);
        }
    },

    'web requests get a limited time' => function (): void {
        foreach ([0 => 25, -1 => 25, 300 => 25, 30 => 25, 20 => 15, 5 => 1] as $maxExecutionTime => $expected) {
            assertSame($expected, TimeBudget::forWeb($maxExecutionTime), (string) $maxExecutionTime);
        }
    },
];
