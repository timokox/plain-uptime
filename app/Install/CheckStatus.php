<?php

declare(strict_types=1);

namespace App\Install;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    /** Blocks the installation. */
    case Error = 'error';
}
