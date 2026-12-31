<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use SensitiveParameter;

/** Whether a domain has the expected DNS records. */
final readonly class DnsType implements MonitorType
{
    /** PHP offers no time limit for DNS. This only plans the time, see Dns for the real one. */
    private const int TIMEOUT_SECONDS = 5;
    private const int MAX_EXPECTED = 20;

    /** @param (Closure(string, int): (list<array<string, mixed>>|null))|null $lookUp replaced in tests */
    public function __construct(private ?Closure $lookUp = null)
    {
    }

    public function isPassive(): bool
    {
        return false;
    }

    public function isParallel(): bool
    {
        return false;
    }

    public function fixedTimeout(): int
    {
        return self::TIMEOUT_SECONDS;
    }

    public function defaults(): array
    {
        return ['domain' => '', 'record_type' => 'A', 'expected' => ''];
    }

    public function toInput(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        return [
            'domain' => $monitor['target'],
            'record_type' => $monitor['settings']['record_type'],
            'expected' => implode("\n", $monitor['settings']['expected']),
        ];
    }

    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored,
        ?string $storedTarget,
    ): TypeInput {
        $input = [
            'domain' => trim(FormInput::text($post, 'domain')),
            'record_type' => FormInput::text($post, 'record_type'),
            'expected' => trim(FormInput::text($post, 'expected')),
        ];
        [$domain, $domainError] = self::domain($input['domain']);
        $isType = isset(DnsRecords::TYPES[$input['record_type']]);
        $expected = self::expected($input['expected'], $isType ? $input['record_type'] : 'TXT');

        return new TypeInput(
            [...$input, 'domain' => $domain ?? $input['domain']],
            [
                'domain' => $domainError,
                'record_type' => $isType ? null : 'monitors.error.choice',
                'expected' => $expected === null ? 'monitors.error.expected' : null,
            ],
            $domain ?? '',
            ['record_type' => $input['record_type'], 'expected' => $expected ?? []],
            $domain ?? '',
        );
    }

    /** Nothing to look up in advance: the check itself is the question. */
    public function host(array $monitor): ?string
    {
        return null;
    }

    public function create(array $monitor, Closure $addresses, int $maxSeconds): DnsCheck
    {
        if ($this->lookUp === null && !Dns::isAvailable()) {
            throw new CheckFailure('dns_unavailable');
        }
        ['record_type' => $type, 'expected' => $expected] = $monitor['settings'];

        return new DnsCheck($monitor['target'], $type, $expected, $this->lookUp ?? Dns::records(...));
    }

    /** @return array{?string, ?string} domain in its usual form, error */
    private static function domain(string $input): array
    {
        if ($input === '') {
            return [null, 'form.error.required'];
        }
        try {
            $domain = TargetUrl::parseHost($input);
        } catch (CheckFailure) {
            return [null, 'monitors.error.domain'];
        }

        return filter_var($domain, FILTER_VALIDATE_IP) === false ? [$domain, null] : [null, 'monitors.error.domain'];
    }

    /** @return list<string>|null one value per line, null when one of them is not possible */
    private static function expected(string $input, string $type): ?array
    {
        $lines = array_filter(array_map(trim(...), explode("\n", $input)), static fn (string $line): bool => $line !== '');
        $values = array_map(
            static fn (string $line): ?string => FormInput::isPlainText($line) ? DnsRecords::normalise($line, $type) : null,
            $lines,
        );

        return in_array(null, $values, true) || count($values) > self::MAX_EXPECTED ? null : array_values(array_unique($values));
    }
}
