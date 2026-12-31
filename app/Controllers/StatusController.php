<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\LoginThrottle;
use App\Core\View;
use App\Status\Accent;
use App\Status\Badge;
use App\Status\LogoStore;
use App\Status\PageAccess;
use App\Status\PageCache;
use App\Status\StatusReport;
use Closure;
use SensitiveParameter;

/** What visitors of a public status page get. Wired up in app/status.php, without a login or a session. */
final class StatusController
{
    /** Their addresses change with every change of the page. */
    private const int ASSET_SECONDS = 86_400;

    /** @param array<string, mixed> $page see StatusPageRepo */
    public function __construct(
        private readonly View $view,
        private readonly array $page,
        private readonly StatusReport $report,
        private readonly PageCache $cache,
        private readonly PageAccess $access,
        private readonly LoginThrottle $throttle,
        private readonly LogoStore $logos,
        private readonly string $clientIp,
        private readonly bool $isHttps,
        private readonly int $now,
    ) {
        $version = ['v' => $page['revision']];
        $view->share([
            'page' => $page,
            'isIndexed' => $this->isIndexed(),
            'styleAddress' => $page['accent'] === null ? null : url("/status/{$page['slug']}/style", $version),
            'logo' => $logos->find($page['logo']),
            'logoAddress' => url("/status/{$page['slug']}/logo", $version),
        ]);
    }

    /** @param mixed $cookie see PageAccess */
    public function show(#[SensitiveParameter] mixed $cookie): string
    {
        // Always before the stored copy is touched.
        if (!$this->access->isAllowed($this->page, $cookie, $this->now)) {
            return $this->passwordForm();
        }

        $variant = implode("\0", [$this->page['revision'], Config::get('version'), Config::get('base_path')]);
        $html = $this->cache->get($this->page['id'], $variant, $this->now, fn (): string => $this->render(
            fn (): string => $this->view->render('status/page', $this->report->of($this->page['id'], $this->now), 'status/layout'),
        ));
        // Only now, so that no proxy keeps an error page.
        header('Cache-Control: ' . ($this->isProtected() ? 'private, no-store' : 'public, max-age=' . PageCache::SECONDS));
        $this->sendRobots();

        return $html;
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     */
    public function enter(#[SensitiveParameter] array $post, array $server): string
    {
        if (!$this->isProtected()) {
            throw new HttpException(405, ['Allow' => 'GET, HEAD']);
        }
        if (!PageAccess::isOwnForm($server)) {
            throw new HttpException(403);
        }

        $limits = $this->throttle->statusPageLimits($this->page['id'], $this->clientIp);
        $retryAt = $this->throttle->reserve($limits, $this->now);
        if ($retryAt !== null) {
            http_response_code(429);
            header('Retry-After: ' . ($retryAt - $this->now));

            return $this->passwordForm(fn (): string => t('login.locked', ['minutes' => (int) ceil(($retryAt - $this->now) / 60)]));
        }
        $password = $post['password'] ?? null;
        if (!is_string($password) || !password_verify($password, $this->page['password_hash'])) {
            http_response_code(422);

            return $this->passwordForm(static fn (): string => t('status.password.wrong'));
        }
        $this->throttle->clear($limits);
        setcookie(PageAccess::cookieName($this->page), $this->access->create($this->page, $this->now), [
            'expires' => $this->now + PageAccess::LIFETIME_SECONDS,
            'path' => Config::get('base_path') === '' ? '/' : encodePath(Config::get('base_path')),
            'secure' => $this->isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        header('Cache-Control: private, no-store');

        return redirect(url("/status/{$this->page['slug']}"));
    }

    public function badge(): string
    {
        // Other websites could not show it anyway: browsers send no cookie along.
        if ($this->isProtected()) {
            throw new HttpException(404);
        }
        $svg = $this->render(fn (): string => Badge::svg($this->report->health($this->page['id'], $this->now)));
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: public, max-age=' . PageCache::SECONDS);

        return $svg;
    }

    public function style(): string
    {
        $accent = $this->page['accent'] ?? throw new HttpException(404);
        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: public, max-age=' . self::ASSET_SECONDS);

        return Accent::css($accent);
    }

    public function logo(): string
    {
        $logo = $this->logos->find($this->page['logo']) ?? throw new HttpException(404);
        header('Content-Type: ' . $logo['type']);
        header('Cache-Control: public, max-age=' . self::ASSET_SECONDS);
        header("Content-Security-Policy: default-src 'none'; sandbox");

        return (string) file_get_contents($logo['file']);
    }

    /** @param Closure(): string|null $error */
    private function passwordForm(?Closure $error = null): string
    {
        header('Cache-Control: private, no-store');
        $this->sendRobots();

        return $this->render(fn (): string => $this->view->render(
            'status/password',
            ['error' => $error === null ? null : $error()],
            'status/layout',
        ));
    }

    /** @param Closure(): string $content */
    private function render(Closure $content): string
    {
        return inLanguage($this->page['locale'], $this->page['timezone'], $content);
    }

    private function sendRobots(): void
    {
        if (!$this->isIndexed()) {
            header('X-Robots-Tag: noindex');
        }
    }

    private function isIndexed(): bool
    {
        return $this->page['is_indexed'] === 1 && !$this->isProtected();
    }

    private function isProtected(): bool
    {
        return $this->page['password_hash'] !== null;
    }
}
