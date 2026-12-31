<?php

declare(strict_types=1);

namespace App\Checks;

use App\Core\Crypto;
use SensitiveParameter;

/** Converts the credentials of a monitor to and from the encrypted form in its settings. */
final readonly class CredentialStore
{
    private const string PURPOSE = 'monitor.credentials';

    public function __construct(private Crypto $crypto)
    {
    }

    private function encrypt(#[SensitiveParameter] Credentials $credentials): ?string
    {
        return $credentials->isEmpty() ? null : $this->crypto->encrypt($credentials->toJson(), self::PURPOSE);
    }

    /**
     * @param array<string, mixed> $settings of a monitor
     * @return array<string, mixed> settings that contain the credentials, if there are any
     */
    public function addTo(array $settings, #[SensitiveParameter] Credentials $credentials): array
    {
        $encrypted = $this->encrypt($credentials);

        return $encrypted === null ? $settings : [...$settings, 'credentials' => $encrypted];
    }

    /**
     * @param array<string, mixed> $monitor
     * @return Credentials|null null when they cannot be read, usually because app_key has changed
     */
    public function read(array $monitor): ?Credentials
    {
        $encrypted = $monitor['settings']['credentials'] ?? null;
        if ($encrypted === null) {
            return new Credentials();
        }
        $json = $this->crypto->decrypt($encrypted, self::PURPOSE);

        return $json === null ? null : Credentials::fromJson($json);
    }
}
