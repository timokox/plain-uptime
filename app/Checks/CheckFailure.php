<?php

declare(strict_types=1);

namespace App\Checks;

use RuntimeException;

/** Ends a check early. The error is a short key such as "dns", see check.error in the language files. */
final class CheckFailure extends RuntimeException
{
    public function __construct(public readonly string $error, public readonly ?string $detail = null)
    {
        parent::__construct($error);
    }
}
