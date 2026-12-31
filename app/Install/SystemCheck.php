<?php

declare(strict_types=1);

namespace App\Install;

use App\Checks\Runner;
use Closure;

/** Finds out whether the hosting package can run the application. */
final class SystemCheck
{
    /** Requested once to test outgoing connections; the page tells the operator. */
    public const string OUTGOING_URL = 'https://example.com';

    /** Answer of /install/ping, which proves that addresses without index.php work. */
    public const string PING_ANSWER = 'install-ping-ok';

    private const array EXTENSIONS = ['pdo_sqlite', 'curl', 'openssl', 'mbstring'];
    private const int OUTGOING_TIMEOUT = 5;
    private const int OWN_ADDRESS_TIMEOUT = 3;

    /** Set after the first request without an answer, so that the page does not wait again and again. */
    private bool $isOwnAddressSilent = false;

    /**
     * @param string|null $origin scheme, host and port of this installation, null if unknown
     * @param Closure(string, int, bool): ?array{status: int, body: string} $http see HttpClient
     */
    public function __construct(
        private readonly string $root,
        private readonly string $basePath,
        private readonly ?string $origin,
        private readonly Closure $http,
    ) {}

    /** @return list<CheckResult> */
    public function all(): array
    {
        return [...$this->blocking(), $this->outgoing(), self::parallelChecks(Runner::canRunParallel()), $this->prettyUrls()];
    }

    /** @return list<CheckResult> what can still change later. PHP no longer writes to config/ then. */
    public function afterInstallation(): array
    {
        return [
            self::extensions(extension_loaded(...)),
            $this->writable('storage'),
            $this->storageProtection(),
            $this->outgoing(),
            self::parallelChecks(Runner::canRunParallel()),
        ];
    }

    /** @return list<CheckResult> the checks that can prevent an installation */
    public function blocking(): array
    {
        return [
            self::phpVersion(PHP_VERSION),
            self::extensions(extension_loaded(...)),
            $this->writable('config'),
            $this->writable('storage'),
            $this->storageProtection(),
        ];
    }

    /** @param list<CheckResult> $results */
    public static function hasError(array $results): bool
    {
        return array_any($results, static fn (CheckResult $result): bool => $result->status === CheckStatus::Error);
    }

    public static function phpVersion(string $version): CheckResult
    {
        $isRecent = version_compare($version, '8.4.0', '>=');

        return new CheckResult(
            'php',
            $isRecent ? CheckStatus::Ok : CheckStatus::Error,
            $isRecent ? 'ok' : 'error',
            ['version' => $version],
        );
    }

    /** @param callable(string): bool $isLoaded */
    public static function extensions(callable $isLoaded): CheckResult
    {
        $missing = array_filter(self::EXTENSIONS, static fn (string $name): bool => !$isLoaded($name));

        return $missing === []
            ? new CheckResult('extensions', CheckStatus::Ok, 'ok')
            : new CheckResult('extensions', CheckStatus::Error, 'error', ['names' => implode(', ', $missing)]);
    }

    public static function parallelChecks(bool $isPossible): CheckResult
    {
        return new CheckResult(
            'parallel_checks',
            $isPossible ? CheckStatus::Ok : CheckStatus::Warning,
            $isPossible ? 'ok' : 'warning',
        );
    }

    /** True when /install/ping is answered without index.php in the address. */
    public function hasPrettyUrls(): bool
    {
        return $this->isPingAnswered('/install/ping');
    }

    private function isPingAnswered(string $address): bool
    {
        $answer = $this->requestOwnAddress(encodePath($this->basePath) . $address);

        return $answer !== null && $answer['status'] === 200 && trim($answer['body']) === self::PING_ANSWER;
    }

    private function prettyUrls(): CheckResult
    {
        // Both ways work equally well, so neither deserves a warning.
        return new CheckResult('pretty_urls', CheckStatus::Ok, $this->hasPrettyUrls() ? 'ok' : 'fallback');
    }

    private function writable(string $directory): CheckResult
    {
        clearstatcache();
        $isWritable = is_dir("{$this->root}/{$directory}") && is_writable("{$this->root}/{$directory}");

        return new CheckResult(
            "{$directory}_writable",
            $isWritable ? CheckStatus::Ok : CheckStatus::Error,
            $isWritable ? 'ok' : 'error',
        );
    }

    private function outgoing(): CheckResult
    {
        $isAnswered = ($this->http)(self::OUTGOING_URL, self::OUTGOING_TIMEOUT, false) !== null;

        return new CheckResult(
            'outgoing',
            $isAnswered ? CheckStatus::Ok : CheckStatus::Warning,
            $isAnswered ? 'ok' : 'warning',
            ['address' => self::OUTGOING_URL],
        );
    }

    /** Puts a file with random content into storage/ and tries to download it. */
    private function storageProtection(): CheckResult
    {
        $unknown = new CheckResult('storage_protected', CheckStatus::Warning, 'warning');
        $content = bin2hex(random_bytes(16));
        $name = 'probe-' . bin2hex(random_bytes(8)) . '.txt';
        $file = "{$this->root}/storage/{$name}";

        if (@file_put_contents($file, $content) === false) {
            return $unknown;
        }
        try {
            $statuses = [];
            foreach ($this->storageAddresses() as $address) {
                $answer = $this->requestOwnAddress(encodePath("{$address}/{$name}"));
                if ($answer !== null && str_contains($answer['body'], $content)) {
                    return new CheckResult('storage_protected', CheckStatus::Error, 'error');
                }
                $statuses[] = $answer['status'] ?? 0;
            }

            // A refusal only counts if this server answers such requests properly otherwise. A firewall
            // or another website under the same address would also say 403 or 404.
            return array_diff($statuses, [403, 404]) === [] && $this->isPingAnswered('/index.php?r=/install/ping')
                ? new CheckResult('storage_protected', CheckStatus::Ok, 'ok')
                : $unknown;
        } finally {
            @unlink($file);
        }
    }

    /** @return list<string> paths under which storage/ would be found if the server delivered it */
    private function storageAddresses(): array
    {
        $addresses = [$this->basePath . '/storage'];
        if (str_ends_with($this->basePath, '/public')) {
            $addresses[] = substr($this->basePath, 0, -strlen('/public')) . '/storage';
        }

        return $addresses;
    }

    /** @return array{status: int, body: string}|null */
    private function requestOwnAddress(string $encodedPath): ?array
    {
        if ($this->origin === null || $this->isOwnAddressSilent) {
            return null;
        }

        $answer = ($this->http)($this->origin . $encodedPath, self::OWN_ADDRESS_TIMEOUT, true);
        $this->isOwnAddressSilent = $answer === null;

        return $answer;
    }
}
