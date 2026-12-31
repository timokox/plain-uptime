<?php

declare(strict_types=1);

namespace App\Checks;

use CurlHandle;

/** Sets up an encrypted connection. curl checks the chain, the name and the dates of the certificate. */
final class TlsCheck extends ConnectCheck
{
    protected const string SCHEME = 'https';

    protected function options(): array
    {
        return [CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_CERTINFO => true];
    }

    protected function evaluate(CurlHandle $handle, int $curlError): CheckResult
    {
        if ($curlError !== CURLE_OK) {
            [$error, $detail] = self::describe($handle, $curlError);
            return new CheckResult(false, error: $error, detail: $detail);
        }
        $connectMs = self::milliseconds($handle, CURLINFO_CONNECT_TIME);
        $totalMs = self::milliseconds($handle, CURLINFO_APPCONNECT_TIME);

        return new CheckResult(
            true,
            $totalMs,
            connectMs: $connectMs,
            tlsMs: $totalMs - $connectMs,
            expiresAt: self::expiry($handle),
        );
    }

    /** End of the server's own certificate, which comes first. Null when curl was built without this feature. */
    private static function expiry(CurlHandle $handle): ?int
    {
        $chain = curl_getinfo($handle, CURLINFO_CERTINFO);
        $certificate = openssl_x509_parse($chain[0]['Cert'] ?? '');

        return $certificate === false ? null : $certificate['validTo_time_t'];
    }
}
