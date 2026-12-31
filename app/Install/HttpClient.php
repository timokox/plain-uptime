<?php

declare(strict_types=1);

namespace App\Install;

/** Small GET requests for the system check. Tests replace it with a closure. */
final class HttpClient
{
    private const int MAX_BODY_BYTES = 4096;
    /** Some servers reject requests without one. */
    private const string USER_AGENT = 'Mozilla/5.0 (compatible; system check)';

    /** @param string $ownServer IP address and port of this server, see Request::serverAddress() */
    public function __construct(private readonly string $ownServer)
    {
    }

    /**
     * @param bool $isOwnServer the request goes to this server, whatever host the address names
     * @return array{status: int, body: string}|null null when there was no answer
     */
    public function __invoke(string $url, int $timeoutSeconds, bool $isOwnServer): ?array
    {
        // Some hosts switch off curl_exec() alone.
        if (!function_exists('curl_init') || !function_exists('curl_exec')) {
            return null;
        }

        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                $body .= $chunk;
                // Any other number than the length of the chunk ends the transfer.
                return strlen($body) > self::MAX_BODY_BYTES ? 0 : strlen($chunk);
            },
        ]);
        if ($isOwnServer) {
            curl_setopt_array($curl, [
                // The host comes from the visitor, who must not be able to choose the target.
                CURLOPT_CONNECT_TO => ['::' . $this->ownServer],
                CURLOPT_PROXY => '',
                // Many private installations use a self-signed certificate, and the request carries no secrets.
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
            ]);
        }
        curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        // A transfer cut off after the headers still counts as an answer.
        return $status === 0 ? null : ['status' => $status, 'body' => $body];
    }
}
