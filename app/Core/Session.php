<?php

declare(strict_types=1);

namespace App\Core;

/** PHP session that starts with the first access, so pages without a form set no cookie. */
final class Session
{
    public function __construct(private readonly string $basePath, private readonly bool $isHttps)
    {
    }

    public function get(string $key): mixed
    {
        $this->start();

        return $_SESSION[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $_SESSION[$key] = $value;
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_start([
            'name' => 'app_session',
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $this->isHttps,
            // Browsers compare the cookie path with the encoded address.
            'cookie_path' => $this->basePath === '' ? '/' : encodePath($this->basePath),
        ]);
    }
}
