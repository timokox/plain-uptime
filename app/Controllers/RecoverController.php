<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DeviceCookie;
use App\Core\PasswordRules;
use App\Core\RecoveryCode;
use App\Core\TwoFactor;
use App\Core\View;
use App\Repos\UserRepo;

/** Sets a new password for the administrator without e-mail. */
final class RecoverController
{
    public function __construct(
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly Auth $auth,
        private readonly UserRepo $users,
        private readonly DeviceCookie $device,
        private readonly RecoveryCode $code,
        private readonly TwoFactor $twoFactor,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        return $this->page();
    }

    /** @param array<string, string> $params */
    public function submit(array $params): string
    {
        $user = $this->users->firstAdmin();
        if ($user === null || !$this->code->isProven($this->now)) {
            return $this->page(isMissing: true);
        }

        $text = static fn (string $field): string => is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
        $errors = PasswordRules::errors($text('password'), $text('password_repeat'));
        if ($errors !== []) {
            http_response_code(422);

            return $this->page($errors);
        }

        $this->code->finish($this->now);
        $user = $this->auth->changePassword($user, $text('password'));
        // Whoever can create the file could delete the second factor from the database as well.
        $this->twoFactor->disable($user['id']);
        $this->auth->logIn($user, $this->now);
        $this->device->send($user, $this->now);

        return redirect(url('/'));
    }

    /** @param array<string, string> $errors field => translation key */
    private function page(array $errors = [], bool $isMissing = false): string
    {
        $isProven = $this->code->isProven($this->now);

        return $this->view->render('recover', [
            'fileName' => $this->code->fileName($this->now),
            'isProven' => $isProven,
            'isMissing' => $isMissing,
            // The name is only for somebody who has proven to be the operator.
            'username' => $isProven ? $this->users->firstAdmin()['username'] ?? '' : '',
            'errors' => $errors,
            'token' => $this->csrf->token(),
        ]);
    }
}
