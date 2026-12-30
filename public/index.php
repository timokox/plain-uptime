<?php

declare(strict_types=1);

use App\Controllers\HomeController;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Router;
use App\Core\View;

require dirname(__DIR__) . '/app/bootstrap.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
    . "frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

$request = Request::fromGlobals($_SERVER, $_GET);
Config::set('base_path', $request->basePath);

$view = new View(Config::get('root') . '/templates');
$home = new HomeController($view);

$router = new Router();
$router->get('/', $home->index(...));

try {
    echo $router->dispatch($request);
} catch (HttpException $exception) {
    http_response_code($exception->status);
    foreach ($exception->headers as $name => $value) {
        header($name . ': ' . $value);
    }
    echo $view->render('error', ['status' => $exception->status]);
}
