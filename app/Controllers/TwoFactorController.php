<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\PasswordCheck;
use App\Core\QrCode;
use App\Core\Session;
use App\Core\Totp;
use App\Core\TwoFactor;
use App\Core\View;

/** Sets up and removes the second factor of the logged-in user. */
final class TwoFactorController
{
    private const string SECRET_KEY = 'two_factor_secret';
    /** With the name of the application in front, a longer account would not fit into the QR code. */
    private const int MAX_ACCOUNT_LENGTH = 42;

    /** @param array<string, mixed> $user the logged-in user */
    public function __construct(
        private readonly View $view,
        private readonly Session $session,
        private readonly TwoFactor $twoFactor,
        private readonly PasswordCheck $passwordCheck,
        private readonly ?string $origin,
        private readonly array $user,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        return $this->page();
    }

    /** @param array<string, string> $params */
    public function enable(array $params): string
    {
        if ($this->twoFactor->isEnabled($this->user['id'])) {
            return redirect(url('/profile/two-factor'));
        }
        $errors = $this->passwordCheck->errors('password', self::text('password'));
        if ($errors !== []) {
            return $this->page($errors);
        }
        $codes = $this->twoFactor->enable($this->user['id'], $this->secret(), self::text('code'), $this->now);
        if ($codes === null) {
            return $this->page(['code' => 'two_factor.error.code']);
        }
        $this->session->set(self::SECRET_KEY, null);

        return $this->codes($codes);
    }

    /** @param array<string, string> $params */
    public function renewCodes(array $params): string
    {
        return $this->change('codes_password', fn (): string => $this->codes($this->twoFactor->renewRecoveryCodes($this->user['id'])));
    }

    /** @param array<string, string> $params */
    public function disable(array $params): string
    {
        return $this->change('disable_password', function (): string {
            $this->twoFactor->disable($this->user['id']);

            return redirect(url('/profile', ['saved' => 'two_factor_off']));
        });
    }

    /** @param callable(): string $change called with the correct password only */
    private function change(string $field, callable $change): string
    {
        if (!$this->twoFactor->isEnabled($this->user['id'])) {
            return redirect(url('/profile/two-factor'));
        }
        $errors = $this->passwordCheck->errors($field, self::text($field));

        return $errors === [] ? $change() : $this->page($errors);
    }

    /**
     * Shown directly instead of after a redirect, so that the codes are stored nowhere.
     *
     * @param list<string> $codes
     */
    private function codes(array $codes): string
    {
        header('Cache-Control: no-store');

        return $this->view->render('two-factor/codes', ['codes' => $codes]);
    }

    /** @param array<string, string> $errors field => translation key */
    private function page(array $errors = []): string
    {
        header('Cache-Control: no-store');
        if ($errors !== []) {
            http_response_code(422);
        }
        if ($this->twoFactor->isEnabled($this->user['id'])) {
            return $this->view->render('two-factor/enabled', [
                'codeCount' => $this->twoFactor->countRecoveryCodes($this->user['id']),
                'errors' => $errors,
            ]);
        }

        $secret = $this->secret();
        $host = parse_url((string) $this->origin, PHP_URL_HOST);
        $account = $this->user['username'] . (is_string($host) ? "@{$host}" : '');
        $uri = Totp::uri(Config::get('name'), $account, $secret, self::MAX_ACCOUNT_LENGTH);

        return $this->view->render('two-factor/setup', [
            'uri' => $uri,
            'path' => QrCode::path($uri),
            'size' => QrCode::SIZE,
            'secret' => implode(' ', str_split($secret, 4)),
            'errors' => $errors,
        ]);
    }

    /** Stays the same until it is confirmed, so that a typing error does not need a new scan. */
    private function secret(): string
    {
        $secret = $this->session->get(self::SECRET_KEY);
        if (!is_string($secret)) {
            $secret = Totp::newSecret();
            $this->session->set(self::SECRET_KEY, $secret);
        }

        return $secret;
    }

    private static function text(string $field): string
    {
        return is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
    }
}
