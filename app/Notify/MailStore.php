<?php

declare(strict_types=1);

namespace App\Notify;

use App\Core\Crypto;
use App\Repos\SettingsRepo;

/** Keeps the mail settings encrypted in the database. */
final readonly class MailStore
{
    private const string NAME = 'mail';
    private const string PURPOSE = 'mail.settings';

    public function __construct(private SettingsRepo $settings, private Crypto $crypto)
    {
    }

    public function save(MailSettings $mail): void
    {
        $json = json_encode(get_object_vars($mail), JSON_THROW_ON_ERROR);
        $this->settings->set(self::NAME, $this->crypto->encrypt($json, self::PURPOSE));
    }

    /** @return MailSettings|null null when there are none or they cannot be read, see isUnreadable() */
    public function read(): ?MailSettings
    {
        $encrypted = $this->settings->get(self::NAME);
        $json = $encrypted === null ? null : $this->crypto->decrypt($encrypted, self::PURPOSE);

        return $json === null ? null : new MailSettings(...json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    /** Usually because app_key has changed. */
    public function isUnreadable(): bool
    {
        return $this->settings->get(self::NAME) !== null && $this->read() === null;
    }
}
