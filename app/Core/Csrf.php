<?php

declare(strict_types=1);

namespace App\Core;

/**
 * One token per session, or per browser as long as there is no session. Every form sends it, scripts
 * use the header X-CSRF-Token instead.
 */
final class Csrf
{
    public const string FIELD = '_token';

    private const string PURPOSE = 'csrf';

    /** @param Visitor|null $visitor null in the installer, which has no key yet and always uses a session */
    public function __construct(private readonly Session $session, private readonly ?Visitor $visitor = null)
    {
    }

    public function token(): string
    {
        if ($this->visitor !== null && !$this->session->exists()) {
            return $this->visitor->secret(self::PURPOSE);
        }
        $token = $this->session->get(self::FIELD);
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::FIELD, $token);
        }

        return $token;
    }

    /**
     * @param array<string, mixed> $post usually $_POST
     * @param array<string, mixed> $server usually $_SERVER
     */
    public function isValid(array $post, array $server): bool
    {
        $sent = $post[self::FIELD] ?? $server['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!is_string($sent) || $sent === '') {
            return false;
        }
        $expected = $this->expected();

        return is_string($expected) && hash_equals($expected, $sent);
    }

    private function expected(): mixed
    {
        if ($this->visitor === null || $this->session->exists()) {
            return $this->session->get(self::FIELD);
        }

        return $this->visitor->isKnown() ? $this->visitor->secret(self::PURPOSE) : null;
    }
}
