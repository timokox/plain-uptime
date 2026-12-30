<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\TargetUrl;
use SensitiveParameter;

/** Sends a request for channels that work over HTTP. Replaced in tests. */
interface HttpSender
{
    /**
     * @param list<string> $headers complete lines
     * @throws ChannelException when there is no answer or its status is not 200 to 299
     */
    public function post(
        #[SensitiveParameter] TargetUrl $url,
        #[SensitiveParameter] array $headers,
        string $body,
        int $timeoutSeconds,
    ): void;
}
