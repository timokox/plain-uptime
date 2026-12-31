<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Captcha;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\DeviceCookie;
use App\Core\LoginThrottle;
use App\Core\TwoFactor;
use App\Core\View;
use App\Repos\UserRepo;

final class AuthController
{
    public function __construct(
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Auth $auth,
        private readonly UserRepo $users,
        private readonly LoginThrottle $throttle,
        private readonly DeviceCookie $device,
        private readonly Captcha $captcha,
        private readonly TwoFactor $twoFactor,
        private readonly string $clientIp,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        return $this->auth->user($this->now) === null ? $this->form() : redirect(url('/'));
    }

    /** @param array<string, string> $params */
    public function submit(array $params): string
    {
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        $user = $this->users->findByUsername($username);
        $isSolved = $this->captcha->isSolved($_POST[Captcha::FIELD] ?? null, $this->now);
        $deviceId = $this->device->id($_COOKIE[DeviceCookie::NAME] ?? null, $user, $this->now);
        $limits = $this->throttle->loginLimits($username, $this->clientIp, $deviceId, $isSolved);

        // Nothing below may differ between a wrong password and an unknown name.
        $retryAt = $this->throttle->reserve($limits, $this->now);
        if ($retryAt !== null) {
            http_response_code(429);
            header('Retry-After: ' . ($retryAt - $this->now));
            $minutes = (int) ceil(($retryAt - $this->now) / 60);

            return $this->form($username, t('login.locked', ['minutes' => $minutes]), hasCaptcha: true);
        }
        if (!$this->auth->isPasswordCorrect($user, $password)) {
            http_response_code(422);

            return $this->form($username, t('login.failed'), hasCaptcha: $isSolved);
        }

        $this->throttle->clear($limits);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $user = $this->auth->changePassword($user, $password);
        }
        if ($this->twoFactor->isEnabled($user['id'])) {
            $this->auth->waitForCode($user, $this->now);

            return redirect(url('/login/code'));
        }
        $this->auth->logIn($user, $this->now);
        $this->device->send($user, $this->now);

        return redirect(url('/'));
    }

    /** @param array<string, string> $params */
    public function showCode(array $params): string
    {
        return $this->auth->userWaitingForCode($this->now) === null ? redirect(url('/login')) : $this->codeForm();
    }

    /** @param array<string, string> $params */
    public function submitCode(array $params): string
    {
        $user = $this->auth->userWaitingForCode($this->now);
        if ($user === null) {
            return redirect(url('/login'));
        }
        $code = is_string($_POST['code'] ?? null) ? $_POST['code'] : '';
        $deviceId = $this->device->id($_COOKIE[DeviceCookie::NAME] ?? null, $user, $this->now);
        $limits = $this->throttle->codeLimits($user['id'], $deviceId);

        $retryAt = $this->throttle->reserve($limits, $this->now);
        if ($retryAt !== null) {
            http_response_code(429);
            header('Retry-After: ' . ($retryAt - $this->now));

            return $this->codeForm(t('login.locked', ['minutes' => (int) ceil(($retryAt - $this->now) / 60)]));
        }
        if (!$this->twoFactor->isCorrect($user['id'], $code, $this->now)) {
            http_response_code(422);

            return $this->codeForm(t('login.code.failed'));
        }

        $this->throttle->clear($limits);
        $this->auth->logIn($user, $this->now);
        $this->device->send($user, $this->now);

        // Shows how many recovery codes are left.
        return redirect(url(TwoFactor::isRecoveryCode($code) ? '/profile/two-factor' : '/'));
    }

    /** @param array<string, string> $params */
    public function logOut(array $params): string
    {
        $this->auth->logOut();

        return redirect(url('/login'));
    }

    private function codeForm(?string $alert = null): string
    {
        return $this->view->render('login-code', ['alert' => $alert, 'token' => $this->csrf->token()]);
    }

    private function form(string $username = '', ?string $alert = null, bool $hasCaptcha = false): string
    {
        return $this->view->render('login', [
            'username' => $username,
            'alert' => $alert,
            'challenge' => $hasCaptcha ? $this->captcha->challenge($this->now) : null,
            'locale' => Config::get('locale'),
            'token' => $this->csrf->token(),
        ]);
    }
}
