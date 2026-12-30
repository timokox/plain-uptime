<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\AddressGuard;
use App\Checks\CheckFailure;
use App\Checks\TargetUrl;
use App\Core\PinnedAddress;
use CurlHandle;
use SensitiveParameter;

final readonly class CurlHttpSender implements HttpSender
{
    private const int MAX_ANSWER_BYTES = 65_536;
    private const array CURL_ERRORS = [
        CURLE_COULDNT_CONNECT => 'connect',
        CURLE_COULDNT_RESOLVE_HOST => 'dns',
        CURLE_OPERATION_TIMEDOUT => 'timeout',
        CURLE_SSL_CONNECT_ERROR => 'tls',
        CURLE_SSL_PEER_CERTIFICATE => 'tls',
        CURLE_SSL_CACERT => 'tls',
    ];

    public function __construct(private AddressGuard $guard, private string $userAgent)
    {
    }

    public function post(
        #[SensitiveParameter] TargetUrl $url,
        #[SensitiveParameter] array $headers,
        string $body,
        int $timeoutSeconds,
    ): void {
        try {
            $addresses = $this->guard->addresses($url->host);
        } catch (CheckFailure $failure) {
            throw new ChannelException($failure->error, $url->host);
        }

        $answer = '';
        $isTooLong = false;
        $curl = curl_init((string) $url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            // Without "Expect", curl does not wait for permission to send the body.
            CURLOPT_HTTPHEADER => [...$headers, 'Expect:'],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            // A proxy from the environment would look up the host again.
            CURLOPT_PROXY => '',
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $curl, string $chunk) use (&$answer, &$isTooLong): int {
                $answer .= $chunk;
                $isTooLong = strlen($answer) > self::MAX_ANSWER_BYTES;

                return $isTooLong ? 0 : strlen($chunk);
            },
        ]);
        PinnedAddress::apply($curl, $url->host, $url->port, $addresses);
        curl_exec($curl);

        $error = curl_errno($curl);
        // Whoever answers at such length has received the message.
        if ($error !== 0 && !$isTooLong) {
            throw new ChannelException(self::CURL_ERRORS[$error] ?? 'other', curl_error($curl));
        }
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status < 200 || $status > 299) {
            throw new ChannelException('status', trim("HTTP {$status} " . strip_tags($answer)));
        }
    }
}
