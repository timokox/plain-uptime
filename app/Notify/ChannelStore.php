<?php

declare(strict_types=1);

namespace App\Notify;

use App\Core\Crypto;
use SensitiveParameter;

/** Encrypts and decrypts the settings of a channel. */
final readonly class ChannelStore
{
    private const string PURPOSE = 'channel.settings';

    public function __construct(private Crypto $crypto)
    {
    }

    /** @param array<string, string> $settings */
    public function encrypt(#[SensitiveParameter] array $settings): string
    {
        return $this->crypto->encrypt(json_encode($settings, JSON_THROW_ON_ERROR), self::PURPOSE);
    }

    /**
     * @param array<string, mixed> $channel see ChannelRepo
     * @return array<string, string>|null null when they cannot be read, usually because app_key has changed
     */
    public function read(array $channel): ?array
    {
        $json = $this->crypto->decrypt($channel['settings_enc'], self::PURPOSE);

        return $json === null ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
