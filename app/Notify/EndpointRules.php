<?php

declare(strict_types=1);

namespace App\Notify;

use App\Checks\AddressGuard;
use App\Checks\CheckFailure;
use App\Checks\TargetUrl;
use SensitiveParameter;

/** What channels with an address that the operator can choose have in common. */
final readonly class EndpointRules
{
    public function __construct(private AddressGuard $guard)
    {
    }

    /** @return string|null translation key */
    public function error(#[SensitiveParameter] string $input): ?string
    {
        try {
            $url = TargetUrl::parse($input);
        } catch (CheckFailure $failure) {
            return $failure->error === 'url_credentials'
                ? 'channels.error.url_credentials'
                : "monitors.error.{$failure->error}";
        }
        $isBlocked = $url->isIpAddress() && !$this->guard->isPrivateAllowed && !AddressGuard::isPublic($url->host);

        return $isBlocked ? 'monitors.error.blocked_address' : null;
    }

    public static function isSameServer(#[SensitiveParameter] string $before, #[SensitiveParameter] string $after): bool
    {
        try {
            return TargetUrl::parse($before)->origin() === TargetUrl::parse($after)->origin();
        } catch (CheckFailure) {
            return false;
        }
    }

    /** The only part of an address that is not secret. */
    public static function host(#[SensitiveParameter] string $url): string
    {
        return TargetUrl::parse($url)->host;
    }
}
