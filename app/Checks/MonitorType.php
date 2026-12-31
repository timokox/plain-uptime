<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use SensitiveParameter;

/** What can be checked. A new type also needs an entry in MonitorTypes, its fields in the form and its texts. */
interface MonitorType
{
    /** Whether the monitor waits for calls instead of checking something. The Runner never sees these. */
    public function isPassive(): bool;

    /** Whether create() returns a CurlCheck. All other checks run one after another. */
    public function isParallel(): bool;

    /** Time limit in seconds for types that do not let people choose one, otherwise null. */
    public function fixedTimeout(): ?int;

    /** @return array<string, mixed> input of an empty form, only the fields of this type */
    public function defaults(): array;

    /**
     * @param array<string, mixed> $monitor see MonitorRepo
     * @return array<string, mixed> input of the form for an existing monitor, without any secret
     */
    public function toInput(array $monitor, #[SensitiveParameter] Credentials $stored): array;

    /**
     * @param array<string, mixed> $post
     * @param Credentials $stored of the monitor before the change
     * @param string|null $storedTarget target of the monitor before the change
     */
    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored,
        ?string $storedTarget,
    ): TypeInput;

    /**
     * The host whose addresses the check asks for first, so that it can be looked up in advance.
     *
     * @param array<string, mixed> $monitor
     * @throws CheckFailure
     */
    public function host(array $monitor): ?string;

    /**
     * @param array<string, mixed> $monitor
     * @param Closure(string): list<string> $addresses see AddressGuard::addresses()
     * @param int $maxSeconds shortens the timeout of the monitor
     * @throws CheckFailure when the check cannot even start
     */
    public function create(array $monitor, Closure $addresses, int $maxSeconds): Check;
}
