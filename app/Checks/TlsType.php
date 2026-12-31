<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use SensitiveParameter;

/** Like TcpType, and the service has to have a valid TLS certificate. Warns before the certificate expires. */
final readonly class TlsType implements MonitorType
{
    public const int MAX_WARN_DAYS = 90;

    private const string DEFAULT_PORT = '443';
    private const string DEFAULT_WARN_DAYS = '14';

    public function __construct(private TcpType $tcp)
    {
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
        return [...$this->tcp->defaults(), 'port' => self::DEFAULT_PORT, 'warn_days' => self::DEFAULT_WARN_DAYS];
    }

    public function toInput(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        return [...$this->tcp->toInput($monitor, $stored), 'warn_days' => (string) $monitor['settings']['warn_days']];
    }

    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored,
        ?string $storedTarget,
    ): TypeInput {
        $tcp = $this->tcp->validate($post, $stored, $storedTarget);
        $warnDays = trim(FormInput::text($post, 'warn_days'));
        $isWarnDays = FormInput::isNumberIn($warnDays, range(1, self::MAX_WARN_DAYS));

        return new TypeInput(
            [...$tcp->input, 'warn_days' => $warnDays],
            [...$tcp->errors, 'warn_days' => $isWarnDays ? null : 'monitors.error.warn_days'],
            $tcp->target,
            ['warn_days' => (int) $warnDays],
            $tcp->input['port'] === self::DEFAULT_PORT ? $tcp->input['host'] : $tcp->suggestedName,
        );
    }

    public function host(array $monitor): string
    {
        return $this->tcp->host($monitor);
    }

    public function create(array $monitor, Closure $addresses, int $maxSeconds): TlsCheck
    {
        ['host' => $host, 'port' => $port] = $this->tcp->toInput($monitor, new Credentials());

        return new TlsCheck($host, (int) $port, $addresses, min($monitor['timeout_seconds'], $maxSeconds));
    }
}
