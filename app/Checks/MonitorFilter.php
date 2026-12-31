<?php

declare(strict_types=1);

namespace App\Checks;

use App\Maintenance\Maintenance;
use App\Repos\MonitorRepo;

/** Which monitors the overview shows. Everything comes from the address and may be anything. */
final readonly class MonitorFilter
{
    private const int MAX_LENGTH = 100;

    private function __construct(public string $state, public string $group, public string $search)
    {
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): self
    {
        $text = static fn (string $name): string => is_string($query[$name] ?? null) && mb_check_encoding($query[$name], 'UTF-8')
            ? mb_substr(trim($query[$name]), 0, self::MAX_LENGTH)
            : '';
        $states = [
            MonitorRepo::STATE_UP, MonitorRepo::STATE_DOWN, Maintenance::STATE, MonitorRepo::STATE_PAUSED, MonitorRepo::STATE_PENDING,
        ];

        return new self(in_array($text('state'), $states, true) ? $text('state') : '', $text('group'), $text('q'));
    }

    /**
     * For the address of the same view, with some values changed.
     *
     * @param array<string, string> $changes
     * @return array<string, string>
     */
    public function query(array $changes = []): array
    {
        return array_filter(
            [...['state' => $this->state, 'group' => $this->group, 'q' => $this->search], ...$changes],
            static fn (string $value): bool => $value !== '',
        );
    }

    /**
     * @param list<array<string, mixed>> $monitors with the state that is shown, see Maintenance::shownState()
     * @return list<array<string, mixed>>
     */
    public function apply(array $monitors): array
    {
        $search = mb_strtolower($this->search);

        return array_values(array_filter($monitors, fn (array $monitor): bool => ($this->state === '' || $monitor['state'] === $this->state)
            && ($this->group === '' || $monitor['group_name'] === $this->group)
            && ($search === '' || str_contains(mb_strtolower("{$monitor['name']}\n{$monitor['target']}"), $search))));
    }
}
