<?php

declare(strict_types=1);

namespace App\Core;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\VerifySolutionOptions;
use InvalidArgumentException;
use TypeError;

/** ALTCHA: the browser proves with a few seconds of computing that an attempt was worth the effort. */
final class Captcha
{
    /** Name of the form field, set by the widget. */
    public const string FIELD = 'altcha';

    /** Has to be shorter than LoginThrottle remembers used solutions. */
    private const int LIFETIME_SECONDS = 600;
    private const int COST = 5000;
    /** Real answers have about 700 bytes. Decoding a huge one would keep the server busy. */
    private const int MAX_BYTES = 4096;

    private readonly Altcha $altcha;

    /** @param int $maxRounds how much the browser has to compute, at least half of it */
    public function __construct(
        Signer $signer,
        private readonly LoginThrottle $throttle,
        private readonly int $maxRounds = 10_000,
    ) {
        $this->altcha = new Altcha($signer->sign('captcha', 'challenge'), $signer->sign('captcha', 'solution'));
    }

    /** @return string JSON for the widget */
    public function challenge(int $now): string
    {
        return $this->altcha->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(),
            cost: self::COST,
            counter: random_int(intdiv($this->maxRounds, 2), $this->maxRounds),
            expiresAt: $now + self::LIFETIME_SECONDS,
        ))->toJson();
    }

    /** Every solution is accepted only once. */
    public function isSolved(mixed $sent, int $now): bool
    {
        if (!is_string($sent) || $sent === '' || strlen($sent) > self::MAX_BYTES) {
            return false;
        }

        try {
            $payload = Payload::fromBase64($sent);
            $result = $this->altcha->verifySolution(new VerifySolutionOptions($payload, new Pbkdf2()));
        } catch (InvalidArgumentException | TypeError) {
            // Made-up content.
            return false;
        }

        return $result->verified && $this->throttle->useOnce((string) $payload->challenge->signature, $now);
    }
}
