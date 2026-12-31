<?php

declare(strict_types=1);

// Answers visitors of a public status page. Loaded by app/web.php before anything that needs a login or a session:
// there is no cookie here, and nothing may reveal targets, causes of failures or internal names.

use App\Core\Config;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Lock;
use App\Core\Migrator;
use App\Core\View;
use App\Install\InstallForm;
use App\Repos\CronRunRepo;
use App\Repos\SettingsRepo;
use App\Repos\StatsRepo;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Stats\Statistics;
use App\Status\Badge;
use App\Status\PageCache;
use App\Status\StatusReport;

return static function (string $slug, bool $isBadge, string $method, int $now): string {
    $storage = Config::get('root') . '/storage';
    $view = new View(Config::get('root') . '/templates');
    try {
        if (!in_array($method, ['GET', 'HEAD'], true)) {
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
        $report = new StatusReport($pages, new StatusMessageRepo($db), new Statistics($db, new StatsRepo($db), new SettingsRepo($db)), new CronRunRepo($db));
        $render = static fn (Closure $content): string => inLanguage($page['locale'], $page['timezone'], $content);
        if ($isBadge) {
            $svg = $render(static fn (): string => Badge::svg($report->health($page['id'], $now)));
            header('Content-Type: image/svg+xml; charset=utf-8');
            header('Cache-Control: public, max-age=' . PageCache::SECONDS);

            return $svg;
        }

        $isIndexed = $page['is_indexed'] === 1;
        $view->share(['isIndexed' => $isIndexed]);
        $variant = implode("\0", [$page['revision'], Config::get('version'), Config::get('base_path')]);

        $cache = new PageCache($storage . '/cache', $storage . '/locks');
        $html = $cache->get($page['id'], $variant, $now, static fn (): string => $render(
            static fn (): string => $view->render('status/page', [...$report->of($page['id'], $now), 'page' => $page], 'status/layout'),
        ));
        // Only now, so that no proxy keeps an error page.
        header('Cache-Control: public, max-age=' . PageCache::SECONDS);
        if (!$isIndexed) {
            header('X-Robots-Tag: noindex');
        }

        return $html;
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

        $view->share(['isIndexed' => false]);

        return $view->render('status/error', [
            'textKey' => match ($exception->status) {
                404 => 'status.not_found',
                503 => 'status.unavailable',
                default => 'error.405',
            },
        ], 'status/layout');
    }
};
