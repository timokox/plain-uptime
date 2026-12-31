<?php

declare(strict_types=1);

namespace App\Checks;

use CurlHandle;

/**
 * A check made of one or more curl transfers. The caller runs them, so that several checks can share
 * curl_multi: as long as next() returns a handle, execute it and pass the outcome to finish().
 */
abstract class CurlCheck implements Check
{
    private const array ERRORS = [
        CURLE_COULDNT_RESOLVE_HOST => 'dns',
        CURLE_COULDNT_CONNECT => 'connect',
        CURLE_OPERATION_TIMEDOUT => 'timeout',
        CURLE_SSL_CONNECT_ERROR => 'tls',
        CURLE_SSL_PEER_CERTIFICATE => 'tls_certificate',
        CURLE_SSL_CACERT => 'tls_certificate',
        CURLE_GOT_NOTHING => 'no_answer',
        CURLE_RECV_ERROR => 'no_answer',
        CURLE_PARTIAL_FILE => 'no_answer',
        CURLE_ABORTED_BY_CALLBACK => 'blocked_address',
    ];

    /** The next request, null when the check is over. */
    abstract public function next(): ?CurlHandle;

    /** @param int $curlError from curl_errno() or curl_multi_info_read() */
    abstract public function finish(int $curlError): void;

    abstract public function result(): CheckResult;

    /** Runs the whole check at once. */
    final public function run(): CheckResult
    {
        while (($handle = $this->next()) !== null) {
            curl_exec($handle);
            $this->finish(curl_errno($handle));
        }

        return $this->result();
    }

    /** @return array{string, string} key and technical text */
    final protected static function describe(CurlHandle $handle, int $curlError): array
    {
        $message = curl_error($handle);

        return [
            self::ERRORS[$curlError] ?? 'other',
            $message !== '' ? $message : (string) curl_strerror($curlError),
        ];
    }

    final protected static function now(): float
    {
        return hrtime(true) / 1e9;
    }
}
