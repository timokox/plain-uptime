<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Recognises the browser of somebody who is not logged in. Only a random cookie is needed for that, so
 * strangers cannot fill the web space with session files.
 */
final class Visitor
{
    private const string COOKIE = 'app_visitor';

    private ?string $id = null;

    public function __construct(
        private readonly Signer $signer,
        private readonly string $basePath,
        private readonly bool $isHttps,
    ) {
        $cookie = $_COOKIE[self::COOKIE] ?? null;
        if (is_string($cookie) && preg_match('/\A[0-9a-f]{32}\z/', $cookie) === 1) {
            $this->id = $cookie;
        }
    }

    public function isKnown(): bool
    {
        return $this->id !== null;
    }

    /** A secret that only this browser and the server know. A new browser gets its cookie here. */
    public function secret(string $purpose): string
    {
        if ($this->id === null) {
            $this->id = bin2hex(random_bytes(16));
            setcookie(self::COOKIE, $this->id, [
                'path' => $this->basePath === '' ? '/' : encodePath($this->basePath),
                'secure' => $this->isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        return $this->signer->sign('visitor', $purpose . "\0" . $this->id);
    }
}
