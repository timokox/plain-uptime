<?php

declare(strict_types=1);

// Answers visitors of a public status page. Loaded by app/web.php before anything that needs a login or a session:
// the only cookie is that of a page with a password, and nothing may reveal targets, causes of failures or internal names.

use App\Controllers\StatusController;
use App\Core\ClientIp;
use App\Core\Config;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Lock;
use App\Core\LoginThrottle;
use App\Core\Migrator;
use App\Core\Request;
use App\Core\Signer;
use App\Core\View;
use App\Install\InstallForm;
use App\Maintenance\Maintenance;
use App\Repos\CronRunRepo;
use App\Repos\LoginAttemptRepo;
use App\Repos\MaintenanceRepo;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Stats\Statistics;
use App\Status\LogoStore;
use App\Status\PageAccess;
use App\Status\PageCache;
use App\Status\StatusReport;

/** @param string $part "" for the page itself, otherwise "badge", "style" or "logo" */
return static function (string $slug, string $part, string $method, int $now): string {
    $storage = Config::get('root') . '/storage';
    $view = new View(Config::get('root') . '/templates');
    try {
        if (!in_array($method, $part === '' ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD'], true)) {
            throw new HttpException(405, ['Allow' => 'GET, HEAD']);
        }
        if (!Config::get('installed')) {
            throw new HttpException(404);
        }

        $db = Db::openExisting($storage . '/' . Config::get('database'));
        $migrator = new Migrator($db, Config::get('root') . '/migrations', new Lock($storage . '/locks', 'migrate'));
        if ($migrator->pending() !== []) {
            throw new HttpException(503, ['Retry-After' => '60']);
        }

        $pages = new StatusPageRepo($db);
        $page = $pages->findBySlug($slug) ?? throw new HttpException(404);
        $report = new StatusReport(
            $pages,
            new StatusMessageRepo($db),
            new Statistics($db, new StatsRepo($db), new SettingsRepo($db)),
            new CronRunRepo($db),
            new Maintenance(new MaintenanceRepo($db)),
        );
        $signer = new Signer(Config::get('app_key'));
        $status = new StatusController(
            $view,
            $page,
            $report,
            new PageCache($storage . '/cache', $storage . '/locks'),
            new PageAccess($signer),
            new LoginThrottle(new LoginAttemptRepo($db), $signer),
            new LogoStore($storage . '/logos'),
            ClientIp::find($_SERVER, Config::get('trusted_proxies')),
            Request::isHttps($_SERVER),
            $now,
        );

        return match (true) {
            $part === 'badge' => $status->badge(),
            $part === 'style' => $status->style(),
            $part === 'logo' => $status->logo(),
            $method === 'POST' => $status->enter($_POST, $_SERVER),
            default => $status->show($_COOKIE[PageAccess::cookieName($page)] ?? null),
        };
    } catch (HttpException | PDOException $exception) {
        if ($exception instanceof PDOException) {
            if (!Db::isBusy($exception)) {
                throw $exception;
            }
            $exception = new HttpException(503, ['Retry-After' => '60']);
        }
        http_response_code($exception->status);
        header('Cache-Control: no-store');
        foreach ($exception->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        Config::set('locale', InstallForm::language(null, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')));

        $view->share(['isIndexed' => false, 'styleAddress' => null]);

        return $view->render('status/error', [
            'textKey' => match ($exception->status) {
                403 => 'status.rejected',
                404 => 'status.not_found',
                503 => 'status.unavailable',
                default => 'error.405',
            },
        ], 'status/layout');
    }
};
