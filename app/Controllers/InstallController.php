<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\View;
use App\Install\Installer;
use App\Install\InstallForm;
use App\Install\SystemCheck;
use Throwable;

final class InstallController
{
    public function __construct(
        private readonly View $view,
        private readonly Csrf $csrf,
        private readonly SystemCheck $checks,
        private readonly Installer $installer,
        private readonly ?string $origin,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        return $this->form(200, [], []);
    }

    /** @param array<string, string> $params */
    public function submit(array $params): string
    {
        ['values' => $values, 'errors' => $errors] = InstallForm::validate($_POST);
        if (!isset($errors['language'])) {
            Config::set('locale', $values['language']);
        }
        if ($errors !== [] || SystemCheck::hasError($this->checks->blocking())) {
            return $this->form(422, $values, $errors);
        }

        try {
            $cronToken = $this->installer->install($values, $this->checks->hasPrettyUrls(), time());
        } catch (HttpException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            error_log('Installation failed: ' . $exception);
            return $this->form(500, $values, [], isFailed: true);
        }

        // Shown directly instead of after a redirect: the token must not end up in an address or a
        // session, and sending the form again is harmless because the installer is locked now.
        header('Cache-Control: no-store');
        return $this->view->render('install/done', [
            'name' => Config::get('name'),
            'cronCommand' => '* * * * * php ' . self::shellPath(Config::get('root') . '/bin/cron.php'),
            'cronUrl' => $this->origin . encodePath(Config::get('base_path')) . '/cron.php?token=' . $cronToken,
        ]);
    }

    /** @param array<string, string> $params */
    public function ping(array $params): string
    {
        header('Content-Type: text/plain; charset=utf-8');
        return SystemCheck::PING_ANSWER;
    }

    /** @param array<string, string> $params */
    public function locked(array $params): string
    {
        throw Installer::alreadyInstalled();
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors field => translation key
     */
    private function form(int $status, array $values, array $errors, bool $isFailed = false): string
    {
        $checks = $this->checks->all();
        http_response_code($status);

        return $this->view->render('install/form', [
            'name' => Config::get('name'),
            'locale' => Config::get('locale'),
            'languages' => InstallForm::LANGUAGES,
            'checks' => $checks,
            'isBlocked' => SystemCheck::hasError($checks),
            'isFailed' => $isFailed,
            'values' => ['username' => $values['username'] ?? '', 'email' => $values['email'] ?? ''],
            'errors' => $errors,
            'tokenField' => Csrf::FIELD,
            'token' => $this->csrf->token(),
        ]);
    }

    /** Quotes a path for the cron line, only if it needs it. */
    private static function shellPath(string $path): string
    {
        return preg_match('#\A[\w/.-]+\z#', $path) === 1 ? $path : "'" . str_replace("'", "'\\''", $path) . "'";
    }
}
