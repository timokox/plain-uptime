<?php

declare(strict_types=1);

use App\Checks\AddressGuard;
use App\Checks\CheckFailure;
use App\Checks\CheckResult;
use App\Checks\Credentials;
use App\Checks\HttpCheck;
use App\Checks\HttpSettings;
use App\Checks\TargetUrl;

$anywhere = static fn (string $host): array => [];

/** Checks an address. Further arguments go to HttpSettings. */
$check = static function (string $url, ?Closure $addresses = null, ?int $maxSeconds = null, mixed ...$settings) use ($anywhere): CheckResult {
    $settings = new HttpSettings(TargetUrl::parse($url), ...$settings);

    return (new HttpCheck($settings, $addresses ?? $anywhere, 'Test', $maxSeconds))->run();
};
$secrets = new Credentials('user', 'pa:ss', ['X-Test' => 'secret']);
$redirect = static fn (string $to, int $code = 302): string => testTarget("/redirect/{$code}?to=" . rawurlencode($to));

return [
    'an expected status is a success with a response time' => function () use ($check): void {
        $result = $check(testTarget('/status/204'));
        assertSame([true, 204, null], [$result->isOk, $result->statusCode, $result->error]);
        assertTrue($result->responseMs !== null && $result->connectMs !== null);
        assertSame(null, $result->tlsMs);
    },

    'another status is a failure' => function () use ($check): void {
        $result = $check(testTarget('/status/404'));
        assertSame([false, 404, 'status'], [$result->isOk, $result->statusCode, $result->error]);
        assertSame(true, $check(testTarget('/status/404'), expectedStatuses: '404')->isOk);
    },

    'a closed port, an unknown host and a slow server have their own errors' => function () use ($check): void {
        testTarget('');
        assertSame('connect', $check('http://127.0.0.1:1/')->error);
        assertSame('dns', $check('http://nope.invalid/', (new AddressGuard(false, fn () => []))->addresses(...))->error);

        $start = microtime(true);
        $result = $check(testTarget('/slow/3000'), timeoutSeconds: 1);
        assertSame([false, null, 'timeout'], [$result->isOk, $result->statusCode, $result->error]);
        // The time limit started before the request did, so curl gets a little less than the whole second.
        assertTrue($result->responseMs >= 950 && microtime(true) - $start < 2);
        assertSame('timeout', $check(testTarget('/slow/3000'), maxSeconds: 1)->error);
    },

    'the time limit covers all redirects and the lookup of the host' => function () use ($check): void {
        $slow = static function (string $host): array {
            usleep(400_000);
            return ['127.0.0.1'];
        };
        $start = microtime(true);
        $loop = testTarget('/redirect/302?to=' . rawurlencode('/redirect/302?to=/status/200'));
        assertSame('timeout', $check($loop, $slow, timeoutSeconds: 1)->error);
        assertTrue(microtime(true) - $start < 1.6);
    },

    'the answer is not read beyond the headers' => function () use ($check): void {
        assertSame(true, $check(testTarget('/endless'), timeoutSeconds: 2)->isOk);
    },

    'every method arrives' => function () use ($check): void {
        foreach (HttpSettings::METHODS as $method) {
            assertSame(200, $check(testTarget("/method/{$method}"), method: $method)->statusCode, $method);
        }
    },

    'redirects are followed only when wanted' => function () use ($check, $redirect): void {
        assertSame(204, $check($redirect('/status/204'))->statusCode);
        assertSame(302, $check($redirect('/status/204'), isFollowingRedirects: false)->statusCode);
        assertSame(304, $check(testTarget('/status/304'))->statusCode);
    },

    'POST becomes GET, unless the status forbids it' => function () use ($check, $redirect): void {
        assertSame(200, $check($redirect('/method/GET', 302), method: 'POST')->statusCode);
        assertSame(200, $check($redirect('/method/POST', 307), method: 'POST')->statusCode);
        assertSame(200, $check($redirect('/method/HEAD', 302), method: 'HEAD')->statusCode);
    },

    'endless redirects and other protocols end the check' => function () use ($check, $redirect): void {
        assertSame('redirects', $check(testTarget('/redirect/302?to='))->error);
        assertSame('redirect_target', $check($redirect('file:///etc/passwd'))->error);
        assertSame('redirect_target', $check($redirect('http://2130706433:8199/'))->error);
    },

    'credentials are sent, also after a redirect on the same server' => function () use ($check, $redirect, $secrets): void {
        assertSame(401, $check(testTarget('/with-secrets'))->statusCode);
        assertSame(200, $check(testTarget('/with-secrets'), credentials: $secrets)->statusCode);
        assertSame(200, $check($redirect('/with-secrets'), credentials: $secrets)->statusCode);
    },

    'credentials never reach another origin, and stay away on the way back' => function () use ($check, $redirect, $secrets): void {
        $other = 'http://localhost:8199';
        assertSame(200, $check($redirect("{$other}/without-secrets"), credentials: $secrets)->statusCode);
        $back = "{$other}/redirect/302?to=" . rawurlencode(testTarget('/without-secrets'));
        assertSame(200, $check($redirect($back), credentials: $secrets)->statusCode);
    },

    'a redirect to an internal address is blocked before the connection' => function () use ($check, $redirect): void {
        // The first host stands for a public one, everything after it goes through the real guard.
        $guard = new AddressGuard(false);
        $asked = [];
        $addresses = static function (string $host) use ($guard, &$asked): array {
            $asked[] = $host;
            return count($asked) === 1 ? ['127.0.0.1'] : $guard->addresses($host);
        };
        foreach (['http://127.0.0.1:8199/', 'http://[::1]:8199/', 'http://169.254.169.254/'] as $to) {
            $asked = [];
            $result = $check($redirect($to), $addresses);
            assertSame([false, 'blocked_address'], [$result->isOk, $result->error], $to);
            assertSame(2, count($asked));
        }
    },

    'the connection uses the checked address and does not ask again' => function () use ($check): void {
        testTarget('');
        $asked = 0;
        $addresses = static function (string $host) use (&$asked): array {
            $asked++;
            return ['127.0.0.1'];
        };
        // The name does not exist, so only the pinned address can answer.
        assertSame(200, $check('http://pinned.invalid:8199/', $addresses)->statusCode);
        assertSame(1, $asked);
    },

    'every redirect is looked up again, so a changed answer is blocked' => function () use ($check): void {
        testTarget('');
        $answers = [['127.0.0.1'], ['10.0.0.1']];
        $addresses = static function (string $host) use (&$answers): array {
            $answer = array_shift($answers);
            return $answer === ['127.0.0.1'] ? $answer : (new AddressGuard(false, static fn (): array => $answer))->addresses($host);
        };
        assertSame('blocked_address', $check('http://rebind.invalid:8199/redirect/302?to=/status/200', $addresses)->error);
    },

    'a connection to an unchecked address is ended before the request' => function () use ($check): void {
        if (!defined('CURLOPT_PREREQFUNCTION')) {
            throw new SkippedTest('needs libcurl 7.80');
        }
        $result = $check(testTarget('/status/200'), static fn (): array => ['1.1.1.1']);
        assertSame(['blocked_address', null], [$result->error, $result->statusCode]);
    },

    'credentials survive storage' => function () use ($secrets): void {
        assertTrue(Credentials::fromJson($secrets->toJson()) == $secrets);
        assertSame([true, false], [(new Credentials())->isEmpty(), $secrets->isEmpty()]);
    },
];
