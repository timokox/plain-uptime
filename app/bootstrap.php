<?php

declare(strict_types=1);

use App\Core\Config;

// Wrapped in a function so that no variables leak into the including file.
(static function (string $root): void {
    spl_autoload_register(static function (string $class) use ($root): void {
        $directories = [
            'App\\' => '/app/',
            'AltchaOrg\\Altcha\\' => '/lib/altcha/src/',
            'PHPMailer\\PHPMailer\\' => '/lib/phpmailer/src/',
        ];
        foreach ($directories as $prefix => $directory) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }
            $file = $root . $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    });

    date_default_timezone_set('UTC');
    // Nobody needs to know which version runs here.
    header_remove('X-Powered-By');

    // PHP writes its own fatal errors and every error_log() call to this file. If the file
    // is not writable, PHP falls back to the log of the web server.
    $logDir = $root . '/storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    ini_set('log_errors', '1');
    ini_set('error_log', $logDir . '/app-' . date('Y-m') . '.log');
    ini_set('display_errors', '0');
    // Keeps function arguments, and with them passwords, out of logged stack traces.
    ini_set('zend.exception_ignore_args', '1');

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        $isSuppressed = (error_reporting() & $severity) === 0;
        $isDeprecation = in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true);
        if ($isSuppressed || $isDeprecation) {
            // PHP's own handler: logs deprecations, so a PHP update by the host does not take the site down.
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    // Installed before the configuration is loaded, because that can fail as well.
    $isDebug = false;
    set_exception_handler(static function (Throwable $exception) use (&$isDebug): void {
        error_log('Uncaught ' . $exception);

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, ($isDebug ? (string) $exception : $exception->getMessage()) . PHP_EOL);
            exit(1);
        }

        while (ob_get_level() > 0 && @ob_end_clean()) {
            // Discard half-rendered output.
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        $details = $isDebug
            ? '<pre>' . htmlspecialchars((string) $exception, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>'
            : '<p>Something went wrong. The details are in the log file.</p>';
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Error 500</title><h1>Error 500</h1>', $details;
    });

    Config::load($root);
    $isDebug = Config::get('debug') === true;

    require_once $root . '/app/helpers.php';
})(dirname(__DIR__));
