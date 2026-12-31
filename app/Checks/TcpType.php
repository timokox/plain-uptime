<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use SensitiveParameter;

/** Whether a port accepts connections. The target is "host:port", with brackets around IPv6. */
final readonly class TcpType implements MonitorType
{
    private const int MAX_PORT = 65535;

    public function __construct(private AddressGuard $guard)
    {
    }

    public static function join(string $host, int $port): string
    {
        return (str_contains($host, ':') ? "[{$host}]" : $host) . ":{$port}";
    }

    public function isPassive(): bool
    {
        return false;
    }

    public function isParallel(): bool
    {
        return true;
    }

    public function fixedTimeout(): ?int
    {
        return null;
    }

    public function defaults(): array
    {
        return ['host' => '', 'port' => ''];
    }

    public function toInput(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        $target = self::parse($monitor['target']);

        return ['host' => $target->host, 'port' => (string) $target->port];
    }

    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored,
        ?string $storedTarget,
    ): TypeInput {
        $host = trim(FormInput::text($post, 'host'));
        $port = trim(FormInput::text($post, 'port'));
        [$checkedHost, $hostError] = $this->checkHost($host);
        $isPort = preg_match('/\A[1-9][0-9]{0,4}\z/', $port) === 1 && (int) $port <= self::MAX_PORT;

        return new TypeInput(
            ['host' => $checkedHost ?? $host, 'port' => $port],
            ['host' => $hostError, 'port' => $isPort ? null : 'monitors.error.port'],
            self::join($checkedHost ?? '', (int) $port),
            [],
            self::join($checkedHost ?? '', (int) $port),
        );
    }

    public function host(array $monitor): string
    {
        return self::parse($monitor['target'])->host;
    }

    public function create(array $monitor, Closure $addresses, int $maxSeconds): TcpCheck
    {
        $target = self::parse($monitor['target']);

        return new TcpCheck($target->host, $target->port, $addresses, min($monitor['timeout_seconds'], $maxSeconds));
    }

    /** @return array{?string, ?string} host in its usual form, error */
    private function checkHost(string $input): array
    {
        if ($input === '') {
            return [null, 'form.error.required'];
        }
        try {
            $host = TargetUrl::parseHost($input);
        } catch (CheckFailure) {
            return [null, 'monitors.error.host'];
        }
        $isAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $isBlocked = $isAddress && !$this->guard->isPrivateAllowed && !AddressGuard::isPublic($host);

        return $isBlocked ? [null, 'monitors.error.blocked_address'] : [$host, null];
    }

    /** @throws CheckFailure */
    private static function parse(string $target): TargetUrl
    {
        return TargetUrl::parse("http://{$target}");
    }
}
