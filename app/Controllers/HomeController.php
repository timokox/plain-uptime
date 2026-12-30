<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\View;

final class HomeController
{
    public function __construct(private readonly View $view)
    {
    }

    /** @param array<string, string> $params */
    public function index(array $params): string
    {
        return $this->view->render('home', [
            'name' => Config::get('name'),
            'version' => Config::get('version'),
        ]);
    }
}
