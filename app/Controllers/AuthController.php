<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Captcha;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\DeviceCookie;
use App\Core\LoginThrottle;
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
        $this->auth->logIn($user, $this->now);
        $this->device->send($user, $this->now);

        return redirect(url('/'));
    }

    /** @param array<string, string> $params */
    public function logOut(array $params): string
    {
        $this->auth->logOut();

        return redirect(url('/login'));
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
