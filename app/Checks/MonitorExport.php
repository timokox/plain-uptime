<?php

declare(strict_types=1);

namespace App\Checks;

/**
 * Writes monitors to a file that MonitorImport can read. Each one holds what its form shows, so secrets
 * stay out: login, header values and the address of a heartbeat.
 */
final readonly class MonitorExport
{
    public const string FORMAT = 'uptime-monitors';
    public const int VERSION = 1;

    /** The form knows only text. */
    private const array NUMBERS = ['interval', 'timeout', 'confirm_failures', 'reminder', 'port', 'warn_days', 'grace'];

    public function __construct(private MonitorTypes $types, private CredentialStore $credentials)
    {
    }

    /** @param list<array<string, mixed>> $monitors see MonitorRepo */
    public function toJson(array $monitors): string
    {
        return json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'monitors' => array_map($this->entry(...), $monitors),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /**
     * @param array<string, mixed> $monitor
     * @return array<string, mixed>
     */
    private function entry(array $monitor): array
    {
        $input = new MonitorForm($this->types->get($monitor['type']))->fromMonitor($monitor, new Credentials());
        unset($input['header_names']);
        foreach (array_intersect(self::NUMBERS, array_keys($input)) as $field) {
            $input[$field] = (int) $input[$field];
        }

        return [
            'type' => $monitor['type'],
            ...$input,
            'is_paused' => $monitor['state'] === 'paused',
            // Also when they cannot be read any more.
            'has_credentials' => $this->credentials->read($monitor)?->isEmpty() !== true,
        ];
    }
}
