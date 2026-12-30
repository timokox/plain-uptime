<?php

declare(strict_types=1);

namespace App\Checks;

final class TimeBudget
{
    private const int MAX_WEB_SECONDS = 25;
    /** Left for everything around the checks. */
    private const int RESERVE_SECONDS = 5;

    /** @param int $maxExecutionTime setting of PHP, 0 means unlimited */
    public static function forWeb(int $maxExecutionTime): int
    {
        return $maxExecutionTime <= 0
            ? self::MAX_WEB_SECONDS
            : max(1, min($maxExecutionTime - self::RESERVE_SECONDS, self::MAX_WEB_SECONDS));
    }
}
