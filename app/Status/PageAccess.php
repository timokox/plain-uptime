<?php

declare(strict_types=1);

namespace App\Status;

use App\Core\Request;
use App\Core\Signer;

/**
 * Lets visitors into status pages with a password. There is no session: a signed cookie for one page proves that
 * the password was right. A new password makes it invalid.
 */
final readonly class PageAccess
{
    public const int LIFETIME_SECONDS = 7 * 86_400;

    public function __construct(private Signer $signer)
    {
    }

    /** @param array<string, mixed> $page */
    public static function cookieName(array $page): string
    {
        return 'app_status_' . $page['id'];
    }

    /** @param array<string, mixed> $page */
    public function create(array $page, int $now): string
    {
        $expiresAt = (string) ($now + self::LIFETIME_SECONDS);

        return $expiresAt . '.' . $this->sign($page, $expiresAt);
    }

    /**
     * @param array<string, mixed> $page
     * @param mixed $cookie value sent by the browser
     */
    public function isAllowed(array $page, mixed $cookie, int $now): bool
    {
        if ($page['password_hash'] === null) {
            return true;
        }

        return is_string($cookie)
            && preg_match('/\A([0-9]{1,12})\.([0-9a-f]{64})\z/', $cookie, $matches) === 1
            && hash_equals($this->sign($page, $matches[1]), $matches[2])
            && (int) $matches[1] > $now;
    }

    /**
     * Stands in for the CSRF token, which would need a session: whether the form was sent from this website.
     *
     * @param array<string, mixed> $server usually $_SERVER
     */
    public static function isOwnForm(array $server): bool
    {
        // Browsers only send this header over HTTPS and to localhost. It is right even behind a proxy.
        $site = $server['HTTP_SEC_FETCH_SITE'] ?? null;
        if ($site !== null) {
            return $site === 'same-origin';
        }
        // Without the scheme, because a proxy may handle HTTPS without telling.
        $own = Request::origin($server);
        $sent = $server['HTTP_ORIGIN'] ?? null;

        return $own !== null && is_string($sent)
            && strtolower((string) preg_replace('#\Ahttps?://#', '', $sent)) === strtolower((string) preg_replace('#\Ahttps?://#', '', $own));
    }

    /** @param array<string, mixed> $page */
    private function sign(array $page, string $expiresAt): string
    {
        return $this->signer->sign('status_page', $page['id'] . "\0" . $expiresAt . "\0" . $page['password_hash']);
    }
}
