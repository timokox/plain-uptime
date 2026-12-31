<?php

declare(strict_types=1);

namespace App\Checks;

/** One check of one target. Checks that use curl extend CurlCheck and run at the same time as others. */
interface Check
{
    public function run(): CheckResult;
}
