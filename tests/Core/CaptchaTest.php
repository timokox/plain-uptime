<?php

declare(strict_types=1);

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use App\Core\Captcha;
use App\Core\Db;
use App\Core\LoginThrottle;
use App\Core\Signer;
use App\Repos\LoginAttemptRepo;

$withCaptcha = static fn (callable $test) => withMigratedDb(function (Db $db) use ($test): void {
    $signer = new Signer(TEST_KEY);
    $test(new Captcha($signer, new LoginThrottle(new LoginAttemptRepo($db), $signer), maxRounds: 10));
});
/** What the widget does in the browser. */
$solve = static function (string $json): string {
    $challenge = Challenge::fromArray(json_decode($json, true));
    $solution = (new Altcha())->solveChallenge(new SolveChallengeOptions(algorithm: new Pbkdf2(), challenge: $challenge));
    return (new Payload($challenge, $solution))->toBase64();
};

return [
    'a solution is accepted once' => fn () => $withCaptcha(function (Captcha $captcha) use ($solve): void {
        $solution = $solve($captcha->challenge(time()));
        assertSame(true, $captcha->isSolved($solution, time()));
        assertSame(false, $captcha->isSolved($solution, time()));
        // The same solution, written differently.
        assertSame(false, $captcha->isSolved(base64_encode(base64_decode($solution) . ' '), time()));
    }),

    'refuses overlong answers without reading them' => fn () => $withCaptcha(
        function (Captcha $captcha) use ($solve): void {
            $solution = base64_decode($solve($captcha->challenge(time())));
            assertSame(false, $captcha->isSolved(base64_encode($solution . str_repeat(' ', 4_000)), time()));
            assertSame(true, $captcha->isSolved(base64_encode($solution), time()));
        },
    ),

    'rejects expired, foreign, unsolved and malformed answers' => fn () => $withCaptcha(
        function (Captcha $captcha) use ($solve): void {
            assertSame(false, $captcha->isSolved($solve($captcha->challenge(time() - 601)), time()));

            $challenge = json_decode($captcha->challenge(time()), true);
            $answer = static fn (array $data): string => base64_encode((string) json_encode($data));
            $wrong = ['counter' => 1, 'derivedKey' => str_repeat('00', 32)];
            $easier = $challenge;
            $easier['parameters']['cost'] = 1;
            foreach ([
                null, '', ['x'], '%%%', base64_encode('[]'), base64_encode('1'),
                $answer(['challenge' => $challenge, 'solution' => $wrong]),
                $answer(['challenge' => $easier, 'solution' => $wrong]),
                $answer(['challenge' => ['parameters' => ['cost' => []]], 'solution' => $wrong]),
                $answer(['challenge' => ['parameters' => []], 'solution' => ['counter' => 'x']]),
            ] as $index => $sent) {
                assertSame(false, $captcha->isSolved($sent, time()), (string) $index);
            }
        },
    ),
];
