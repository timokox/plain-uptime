<?php

declare(strict_types=1);

namespace App\Checks;

use Closure;
use LogicException;
use SensitiveParameter;

/** Waits for calls from outside, such as from a backup script, see Heartbeats. There is no target to check. */
final readonly class HeartbeatType implements MonitorType
{
    /** How late a call may be, in seconds. Cron jobs of others are not punctual either. */
    public const array GRACES = [60, 300, 600, 900, 1800, 3600, 10800, 21600, 43200, 86400];

    public function isPassive(): bool
    {
        return true;
    }

    public function isParallel(): bool
    {
        return false;
    }

    /** Without a meaning here, but every monitor has one. */
    public function fixedTimeout(): int
    {
        return 1;
    }

    public function defaults(): array
    {
        return ['grace' => '300'];
    }

    public function toInput(array $monitor, #[SensitiveParameter] Credentials $stored): array
    {
        return ['grace' => (string) $monitor['settings']['grace_seconds']];
    }

    public function validate(
        #[SensitiveParameter] array $post,
        #[SensitiveParameter] Credentials $stored,
        ?string $storedTarget,
    ): TypeInput {
        $grace = FormInput::text($post, 'grace');

        return new TypeInput(
            ['grace' => $grace],
            [
                'name' => trim(FormInput::text($post, 'name')) === '' ? 'form.error.required' : null,
                'grace' => FormInput::isNumberIn($grace, self::GRACES) ? null : 'monitors.error.choice',
            ],
            '',
            ['grace_seconds' => (int) $grace],
            '',
        );
    }

    public function host(array $monitor): ?string
    {
        return null;
    }

    public function create(array $monitor, Closure $addresses, int $maxSeconds): never
    {
        throw new LogicException('A heartbeat is not checked, it waits for calls.');
    }
}
