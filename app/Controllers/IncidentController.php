<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\View;
use App\Repos\IncidentRepo;

/** Lists the incidents of all monitors. */
final class IncidentController
{
    private const int PER_PAGE = 25;

    public function __construct(
        private readonly View $view,
        private readonly IncidentRepo $incidents,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function index(array $params): string
    {
        $page = self::page();
        // One more than shown tells whether there is another page.
        $incidents = $this->incidents->latest($this->now, self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE);
        if ($incidents === [] && $page > 1) {
            throw new HttpException(404);
        }

        return $this->view->render('incidents', [
            'incidents' => array_slice($incidents, 0, self::PER_PAGE),
            'page' => $page,
            'hasOlder' => count($incidents) > self::PER_PAGE,
        ]);
    }

    private static function page(): int
    {
        $page = $_GET['page'] ?? '1';
        if (!is_string($page) || preg_match('/\A[1-9][0-9]{0,8}\z/', $page) !== 1) {
            throw new HttpException(404);
        }

        return (int) $page;
    }
}
