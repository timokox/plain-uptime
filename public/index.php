<?php

declare(strict_types=1);

use App\Controllers\HomeController;
use App\Controllers\InstallController;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Install\HttpClient;
use App\Install\Installer;
use App\Install\InstallForm;
use App\Install\SystemCheck;

// Older versions cannot even read the other files. So that this message appears instead of an
// empty page, this file only uses syntax that PHP 7 understands.
if (PHP_VERSION_ID < 80400) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('PHP 8.4 or newer is required, this website runs PHP ' . PHP_VERSION . '. '
        . "Please choose a newer version in the control panel of your host.\n\n"
        . 'Benötigt wird PHP 8.4 oder neuer, diese Website läuft mit PHP ' . PHP_VERSION . '. '
        . "Bitte wählen Sie in der Verwaltungsoberfläche Ihres Hosters eine neuere Version.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
    . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

$request = Request::fromGlobals($_SERVER, $_GET);
Config::set('base_path', $request->basePath);

$isInstalled = Config::get('installed');
if (!$isInstalled) {
    Config::set('locale', InstallForm::language(
        $_GET['lang'] ?? null,
        (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')
    ));
}

$root = Config::get('root');
$origin = Request::origin($_SERVER);
$csrf = new Csrf(new Session($request->basePath, Request::isHttps($_SERVER)));
$view = new View($root . '/templates');
$home = new HomeController($view);
// Requests to this server itself use the scheme it really speaks, not the one a proxy or visitor reports.
$ownOrigin = Request::origin(array_diff_key($_SERVER, ['HTTP_X_FORWARDED_PROTO' => true]));
$httpClient = new HttpClient(Request::serverAddress($_SERVER));
$checks = new SystemCheck($root, $request->basePath, $ownOrigin, Closure::fromCallable($httpClient));
$install = new InstallController($view, $csrf, $checks, new Installer($root), $origin);

$router = new Router();
$router->get('/', [$home, 'index']);
$router->get('/install', [$install, $isInstalled ? 'locked' : 'show']);
$router->post('/install', [$install, $isInstalled ? 'locked' : 'submit']);
if (!$isInstalled) {
    $router->get('/install/ping', [$install, 'ping']);
}

try {
    // Checked here for every POST, so that no controller can forget it.
    if ($request->method === 'POST' && !$csrf->isValid($_POST, $_SERVER)) {
        throw new HttpException(403);
    }

    // Missing files, such as a favicon, get a plain 404 instead of the installer.
    $isInstallerPath = in_array($request->path, ['/install', '/install/ping'], true);
    $isFilePath = strpos(basename($request->path), '.') !== false;
    if (!$isInstalled && !$isInstallerPath && !$isFilePath) {
        header('Location: ' . url('/install'), true, 302);
        exit;
    }

    echo $router->dispatch($request);
} catch (HttpException $exception) {
    http_response_code($exception->status);
    foreach ($exception->headers as $name => $value) {
        header($name . ': ' . $value);
    }
    echo $view->render('error', [
        'status' => $exception->status,
        'textKey' => $exception->textKey ?? "error.{$exception->status}",
    ]);
}
