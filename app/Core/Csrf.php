<?php

declare(strict_types=1);

namespace App\Core;

/** One token per session. Every form sends it, scripts use the header X-CSRF-Token instead. */
final class Csrf
{
    public const string FIELD = '_token';

    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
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
        $expected = $this->session->get(self::FIELD);

        return is_string($expected) && hash_equals($expected, $sent);
    }
}
