<?php

declare(strict_types=1);

namespace App\Checks;

use CurlHandle;

/** Connects to a port. */
final class TcpCheck extends ConnectCheck
{
    protected function evaluate(CurlHandle $handle, int $curlError): CheckResult
    {
        if ($curlError === CURLE_OK) {
            return new CheckResult(true, self::milliseconds($handle, CURLINFO_CONNECT_TIME));
        }
        [$error, $detail] = self::describe($handle, $curlError);

        return new CheckResult(false, error: $error, detail: $detail);
    }
}
