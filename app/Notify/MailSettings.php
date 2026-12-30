<?php

declare(strict_types=1);

namespace App\Notify;

use SensitiveParameter;

/** How the whole application sends e-mail. */
final readonly class MailSettings
{
    public const string STARTTLS = 'starttls';
    public const string TLS = 'tls';
    public const string UNENCRYPTED = 'none';
    public const array ENCRYPTIONS = [self::STARTTLS, self::TLS, self::UNENCRYPTED];

    public function __construct(
        public string $from,
        /** Empty: PHP's mail() instead of SMTP. */
        public string $host = '',
        public int $port = 587,
        public string $encryption = self::STARTTLS,
        /** Empty: no login. */
        public string $username = '',
        #[SensitiveParameter] public string $password = '',
    ) {}

    /** Whether the password goes to the same server and in the same way. */
    public function isSameServer(self $other): bool
    {
        return [$this->host, $this->port, $this->encryption] === [$other->host, $other->port, $other->encryption];
    }
}
