<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DeviceCookie;
use App\Core\LoginThrottle;
use App\Core\PasswordRules;
use App\Core\View;
use App\Install\InstallForm;
use App\Repos\UserRepo;
use DateTimeZone;
use SensitiveParameter;

final class ProfileController
{
    /** @param array<string, mixed> $user the logged-in user */
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly UserRepo $users,
        private readonly LoginThrottle $throttle,
        private readonly DeviceCookie $device,
        private readonly array $user,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $saved = $_GET['saved'] ?? null;

        return $this->page(saved: in_array($saved, ['account', 'settings', 'password'], true) ? $saved : null);
    }

    /** @param array<string, string> $params */
    public function save(array $params): string
    {
        $language = $_POST['language'] ?? null;
        $timezone = $_POST['timezone'] ?? null;
        $errors = array_filter([
            'language' => in_array($language, InstallForm::LANGUAGES, true) ? null : 'form.error.language',
            'timezone' => in_array($timezone, DateTimeZone::listIdentifiers(), true) ? null : 'form.error.timezone',
        ]);
        if ($errors !== []) {
            return $this->page($errors);
        }
        $this->users->setPreferences($this->user['id'], $language, $timezone);

        return redirect(url('/profile', ['saved' => 'settings']));
    }

    /**
     * Needs the password, because whoever controls the e-mail address can set a new one.
     *
     * @param array<string, string> $params
     */
    public function saveAccount(array $params): string
    {
        $text = static fn (string $field): string => is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
        $account = ['username' => trim($text('username')), 'email' => trim($text('email'))];
        $errors = array_filter(InstallForm::accountErrors($account['username'], $account['email']));
        $other = $errors === [] ? $this->users->findByUsername($account['username']) : null;
        if ($other !== null && $other['id'] !== $this->user['id']) {
            $errors = ['username' => 'profile.error.username_taken'];
        }
        $errors = $errors !== [] ? $errors : $this->passwordErrors('account_password', $text('account_password'));
        if ($errors !== []) {
            return $this->page($errors, account: $account);
        }
        $this->users->setAccount($this->user['id'], $account['username'], $account['email']);

        return redirect(url('/profile', ['saved' => 'account']));
    }

    /** @param array<string, string> $params */
    public function changePassword(array $params): string
    {
        $text = static fn (string $field): string => is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
        $errors = PasswordRules::errors($text('password'), $text('password_repeat'));
        if ($errors !== []) {
            return $this->page($errors);
        }

        $errors = $this->passwordErrors('current_password', $text('current_password'));
        if ($errors !== []) {
            return $this->page($errors);
        }

        $user = $this->auth->changePassword($this->user, $text('password'));
        $this->auth->logIn($user, $this->now);
        $this->device->send($user, $this->now);

        return redirect(url('/profile', ['saved' => 'password']));
    }

    /** @return array<string, string> field => translation key, empty when it is the current password */
    private function passwordErrors(string $field, #[SensitiveParameter] string $password): array
    {
        // Somebody at an unlocked computer must not be able to guess without limit.
        $limits = $this->throttle->passwordChangeLimits($this->user['id']);
        if ($this->throttle->reserve($limits, $this->now) !== null) {
            return [$field => 'profile.error.locked'];
        }
        if (!$this->auth->isPasswordCorrect($this->user, $password)) {
            return [$field => 'profile.error.current_password'];
        }
        $this->throttle->clear($limits);

        return [];
    }

    /**
     * @param array<string, string> $errors field => translation key
     * @param array<string, string>|null $account input to show again
     */
    private function page(array $errors = [], ?string $saved = null, ?array $account = null): string
    {
        if ($errors !== []) {
            http_response_code(422);
        }

        return $this->view->render('profile', [
            'errors' => $errors,
            'saved' => $saved,
            'account' => $account ?? ['username' => $this->user['username'], 'email' => $this->user['email']],
            'now' => $this->now,
            'languages' => InstallForm::LANGUAGES,
            'timezones' => self::timezonesByRegion(),
        ]);
    }

    /** @return array<string, list<string>> region => identifiers */
    private static function timezonesByRegion(): array
    {
        $regions = [];
        foreach (DateTimeZone::listIdentifiers() as $identifier) {
            $regions[explode('/', $identifier)[0]][] = $identifier;
        }

        return $regions;
    }
}
