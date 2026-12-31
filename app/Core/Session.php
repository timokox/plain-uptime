<?php

declare(strict_types=1);

namespace App\Core;

/** PHP session that starts with the first access, so pages without a form set no cookie. */
final class Session
{
    /** Without any request for this long, the session ends. */
    public const int IDLE_SECONDS = 12 * 3600;

    private const string COOKIE = 'app_session';

    /**
     * @param string|null $directory where the session files go, null for the setting of the server.
     *        Hosts may share that one between customers.
     */
    public function __construct(
        private readonly string $basePath,
        private readonly bool $isHttps,
        private readonly ?string $directory = null,
    ) {}

    /**
     * True when the browser has sent a session, without starting one. PHP would create a file even for
     * an invented ID, so the file has to be there already.
     */
    public function exists(): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        $id = $_COOKIE[self::COOKIE] ?? null;
        if (!is_string($id) || preg_match('/\A[a-zA-Z0-9,-]{1,256}\z/', $id) !== 1) {
            return false;
        }

        return $this->directory === null || !is_dir($this->directory) || is_file("{$this->directory}/sess_{$id}");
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

    /** Saves the data and lets other requests of the same browser continue. The next access opens it again. */
    public function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /** Continues with a new ID and no data. The old ID becomes useless, which matters whenever rights change. */
    public function restart(): void
    {
        $this->start();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_start([
            'name' => self::COOKIE,
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $this->isHttps,
            // Browsers compare the cookie path with the encoded address.
            'cookie_path' => $this->basePath === '' ? '/' : encodePath($this->basePath),
            ...$this->storage(),
        ]);
    }

    /** @return array<string, string|int> */
    private function storage(): array
    {
        if ($this->directory === null) {
            return [];
        }
        // The second is_dir() covers another request creating the directory at the same moment.
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700) && !is_dir($this->directory)) {
            // The installer has to be able to say that storage/ is not writable.
            return [];
        }

        return [
            'save_handler' => 'files',
            'save_path' => $this->directory,
            // Some systems switch this off and clean up only their own directory.
            'gc_probability' => 1,
            'gc_divisor' => 100,
            'gc_maxlifetime' => self::IDLE_SECONDS,
        ];
    }
}
