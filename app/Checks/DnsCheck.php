<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;

/** Asks for the records of a domain. Never connects to what they name, so internal addresses are allowed. */
final readonly class DnsCheck implements Check
{
    private const int MAX_DETAIL_LENGTH = 500;

    /**
     * @param string $type key of DnsRecords::TYPES
     * @param list<string> $expected see DnsRecords::normalise(); empty: any record will do
     * @param Closure(string, int): (list<array<string, mixed>>|null) $lookUp see Dns::records()
     */
    public function __construct(
        private string $domain,
        private string $type,
        private array $expected,
        private Closure $lookUp,
    ) {}

    public function run(): CheckResult
    {
        $start = hrtime(true);
        $records = ($this->lookUp)($this->domain, DnsRecords::TYPES[$this->type]);
        $milliseconds = intdiv(hrtime(true) - $start, 1_000_000);
        if ($records === null) {
            return new CheckResult(false, error: 'dns_failed');
        }

        $found = array_values(array_filter(
            array_map(fn (array $record): ?string => DnsRecords::value($record, $this->type), $records),
            static fn (?string $value): bool => $value !== null,
        ));
        sort($found);
        if ($found === []) {
            return new CheckResult(false, $milliseconds, error: 'dns_missing');
        }
        if (!DnsRecords::containsAll($this->expected, $found, $this->type)) {
            $detail = mb_strimwidth(mb_scrub(implode(', ', $found), 'UTF-8'), 0, self::MAX_DETAIL_LENGTH, '…', 'UTF-8');

            return new CheckResult(false, $milliseconds, error: 'dns_different', detail: $detail);
        }

        return new CheckResult(true, $milliseconds);
    }
}
