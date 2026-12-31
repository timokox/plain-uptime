<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DeviceCookie;
use App\Core\LoginThrottle;
use App\Core\PasswordReset;
use App\Core\PasswordRules;
use App\Core\TwoFactor;
use App\Core\View;
use App\Notify\MailForm;
use Closure;
use SensitiveParameter;

/** Sets a new password with a link sent by e-mail. Without e-mail, RecoverController takes over. */
final class ResetController
{
    /** @param Closure(): bool $isAvailable whether e-mail is set up and the database up to date */
    public function __construct(
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Auth $auth,
        private readonly PasswordReset $reset,
        private readonly LoginThrottle $throttle,
        private readonly DeviceCookie $device,
        private readonly TwoFactor $twoFactor,
        private readonly Closure $isAvailable,
        private readonly string $clientIp,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        if (!($this->isAvailable)()) {
            return redirect(url('/recover'));
        }

        return $this->page(isSent: ($_GET['notice'] ?? null) === 'sent');
    }

    /** @param array<string, string> $params */
    public function request(array $params): string
    {
        if (!($this->isAvailable)()) {
            return redirect(url('/recover'));
        }
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        if (!MailForm::isAddress($email)) {
            http_response_code(422);
            return $this->page($email, 'install.error.email');
        }

        // Nothing below may depend on whether a user has this address.
        $retryAt = $this->throttle->reserve($this->throttle->resetLimits($email, $this->clientIp), $this->now);
        if ($retryAt !== null) {
            http_response_code(429);
            header('Retry-After: ' . ($retryAt - $this->now));
            return $this->page($email, minutesLocked: (int) ceil(($retryAt - $this->now) / 60));
        }
        $this->reset->request($email, $this->now);

        return redirect(url('/reset', ['notice' => 'sent']));
    }

    /**
     * Only shows the form. Mail programs open links in advance, and that must not use up the token.
     *
     * @param array<string, string> $params
     */
    public function showPassword(array $params): string
    {
        if (!($this->isAvailable)()) {
            return redirect(url('/recover'));
        }

        return $this->passwordPage($params['token']);
    }

    /** @param array<string, string> $params */
    public function savePassword(array $params): string
    {
        if (!($this->isAvailable)()) {
            return redirect(url('/recover'));
        }
        $text = static fn (string $field): string => is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
        $errors = PasswordRules::errors($text('password'), $text('password_repeat'));
        if ($errors !== []) {
            return $this->passwordPage($params['token'], $errors);
        }
        $user = $this->reset->redeem($params['token'], $this->now);
        if ($user === null) {
            return $this->passwordPage($params['token']);
        }

        $user = $this->auth->changePassword($user, $text('password'));
        if ($this->twoFactor->isEnabled($user['id'])) {
            // Access to the mailbox alone is not enough.
            $this->auth->waitForCode($user, $this->now);

            return redirect(url('/login/code'));
        }
        $this->auth->logIn($user, $this->now);
        $this->device->send($user, $this->now);

        return redirect(url('/'));
    }

    private function page(
        string $email = '',
        ?string $error = null,
        ?int $minutesLocked = null,
        bool $isSent = false,
    ): string {
        return $this->view->render('reset/request', [
            'email' => $email,
            'error' => $error,
            'minutesLocked' => $minutesLocked,
            'isSent' => $isSent,
            'token' => $this->csrf->token(),
        ]);
    }

    /** @param array<string, string> $errors field => translation key */
    private function passwordPage(#[SensitiveParameter] string $resetToken, array $errors = []): string
    {
        // The address of the page contains the secret.
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $user = $this->reset->user($resetToken, $this->now);
        if ($user === null || $errors !== []) {
            http_response_code($user === null ? 404 : 422);
        }

        return $this->view->render('reset/password', [
            'username' => $user['username'] ?? null,
            'resetToken' => $resetToken,
            'errors' => $errors,
            'token' => $this->csrf->token(),
        ]);
    }
}
