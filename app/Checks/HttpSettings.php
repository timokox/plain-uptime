<?php

declare(strict_types=1);

namespace App\Checks;

use SensitiveParameter;

/** What an HTTP monitor asks for, with decrypted credentials. */
final readonly class HttpSettings
{
    public const array METHODS = ['GET', 'HEAD', 'POST'];

    public function __construct(
        public TargetUrl $url,
        public string $method = 'GET',
        public int $timeoutSeconds = 10,
        public string $expectedStatuses = StatusCodes::DEFAULT,
        public bool $isFollowingRedirects = true,
        #[SensitiveParameter] public Credentials $credentials = new Credentials(),
        /** Without it, the answer is not read beyond the headers. */
        public ?Keyword $keyword = null,
    ) {}
}
