<?php

declare(strict_types=1);

namespace App\Core;

use App\Repos\TwoFactorRepo;
use SensitiveParameter;

/** Second factor for the login: a code from an app, or one of the recovery codes. */
final readonly class TwoFactor
{
    private const string PURPOSE = 'two_factor';
    private const int RECOVERY_CODES = 10;
    /** 80 random bits, so a plain hash is enough and guessing hopeless. */
    private const int RECOVERY_BYTES = 10;

    public function __construct(private TwoFactorRepo $repo, private Crypto $crypto)
    {
    }

    public function isEnabled(int $userId): bool
    {
        return $this->repo->find($userId) !== null;
    }

    /**
     * @param string $code from the app, to prove that it knows the secret
     * @return list<string>|null recovery codes, null when the code is wrong
     */
    public function enable(int $userId, #[SensitiveParameter] string $secret, #[SensitiveParameter] string $code, int $now): ?array
    {
        $step = Totp::step($secret, self::normalise($code), $now);
        if ($step === null) {
            return null;
        }
        $codes = self::newCodes();
        $this->repo->create($userId, $this->crypto->encrypt($secret, self::PURPOSE), $step, self::hashes($codes), $now);

        return $codes;
    }

    public function disable(int $userId): void
    {
        if ($this->isEnabled($userId)) {
            $this->repo->delete($userId);
        }
    }

    /** Each code works only once. */
    public function isCorrect(int $userId, #[SensitiveParameter] string $code, int $now): bool
    {
        $code = self::normalise($code);
        if (self::isRecoveryCode($code)) {
            return $this->repo->useCode($userId, self::hash($code));
        }
        // Null when app_key has changed. Recovery codes still work then.
        $secret = $this->crypto->decrypt($this->repo->find($userId)['secret_enc'] ?? '', self::PURPOSE);
        $step = $secret === null ? null : Totp::step($secret, $code, $now);

        return $step !== null && $this->repo->useStep($userId, $step);
    }

    public static function isRecoveryCode(#[SensitiveParameter] string $code): bool
    {
        return strlen(self::normalise($code)) === self::RECOVERY_BYTES * 8 / 5;
    }

    public function countRecoveryCodes(int $userId): int
    {
        return $this->repo->countCodes($userId);
    }

    /** @return list<string> the old ones stop working */
    public function renewRecoveryCodes(int $userId): array
    {
        $codes = self::newCodes();
        $this->repo->replaceCodes($userId, self::hashes($codes));

        return $codes;
    }

    /** @return list<string> */
    private static function newCodes(): array
    {
        return array_map(
            static fn (): string => implode('-', str_split(strtolower(Totp::base32(random_bytes(self::RECOVERY_BYTES))), 4)),
            range(1, self::RECOVERY_CODES),
        );
    }

    /**
     * @param list<string> $codes
     * @return list<string>
     */
    private static function hashes(#[SensitiveParameter] array $codes): array
    {
        return array_map(static fn (string $code): string => self::hash(self::normalise($code)), $codes);
    }

    private static function hash(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', $code);
    }

    /** People type codes with spaces, dashes and capitals. */
    private static function normalise(#[SensitiveParameter] string $code): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', $code));
    }
}
