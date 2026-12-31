<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\View;
use App\Install\InstallForm;
use App\Notify\ChannelForm;
use App\Repos\MonitorRepo;
use App\Repos\StatusMessageRepo;
use App\Repos\StatusPageRepo;
use App\Status\PageCache;
use App\Status\StatusPageForm;
use DateTimeZone;

/** Pages to list, create, change and delete public status pages. Visitors get theirs from app/status.php. */
final class StatusPageController
{
    private const array NOTICES = ['created', 'changed', 'deleted', 'message_deleted'];

    private const int SHOWN_MESSAGES = 20;

    /**
     * @param array<string, mixed> $user the logged-in user
     * @param string $baseUrl address of the installation, for addresses to pass on
     */
    public function __construct(
        private readonly View $view,
        private readonly StatusPageRepo $pages,
        private readonly StatusMessageRepo $messages,
        private readonly MonitorRepo $monitors,
        private readonly PageCache $cache,
        private readonly array $user,
        private readonly string $baseUrl,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function index(array $params): string
    {
        return $this->view->render('status-pages/index', ['pages' => $this->pages->all(), 'notice' => self::notice()]);
    }

    /** @param array<string, string> $params */
    public function showNew(array $params): string
    {
        return $this->formPage([
            'title' => '',
            'slug' => '',
            'locale' => $this->user['locale'],
            'timezone' => $this->user['timezone'],
            'is_indexed' => false,
            'monitors' => [],
        ]);
    }

    /** @param array<string, string> $params */
    public function create(array $params): string
    {
        ['input' => $input, 'errors' => $errors, 'names' => $names] = $this->validate();
        if ($errors === []) {
            $id = $this->pages->create(self::values($input), $names, $this->now);
            if ($id !== null) {
                return redirect(url("/status-pages/{$id}", ['notice' => 'created']));
            }
            $errors = ['slug' => 'status_pages.error.slug_taken'];
        }

        return $this->formPage($input, $errors);
    }

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $page = $this->page($params);
        $rows = [];
        foreach ($this->pages->monitors($page['id']) as $index => $monitor) {
            $rows[$monitor['id']] = ['is_shown' => true, 'name' => $monitor['name'], 'position' => (string) ($index + 1)];
        }

        return $this->formPage([...$page, 'is_indexed' => $page['is_indexed'] === 1, 'monitors' => $rows], [], $page);
    }

    /** @param array<string, string> $params */
    public function update(array $params): string
    {
        $page = $this->page($params);
        ['input' => $input, 'errors' => $errors, 'names' => $names] = $this->validate();
        if ($errors === []) {
            if ($this->pages->update($page['id'], self::values($input), $names)) {
                $this->cache->forget($page['id']);

                return redirect(url("/status-pages/{$page['id']}", ['notice' => 'changed']));
            }
            $errors = ['slug' => 'status_pages.error.slug_taken'];
        }

        return $this->formPage($input, $errors, $page);
    }

    /** @param array<string, string> $params */
    public function showDelete(array $params): string
    {
        return $this->view->render('status-pages/delete', ['page' => $this->page($params)]);
    }

    /** @param array<string, string> $params */
    public function delete(array $params): string
    {
        $page = $this->page($params);
        $this->pages->delete($page['id']);
        $this->cache->forget($page['id']);

        return redirect(url('/status-pages', ['notice' => 'deleted']));
    }

    /** @return array{input: array<string, mixed>, errors: array<string, string>, names: array<int, string>} */
    private function validate(): array
    {
        return StatusPageForm::validate($_POST, array_column($this->monitors->all(), 'id'));
    }

    /**
     * @param array<string, mixed> $input see StatusPageForm
     * @param array<string, string> $errors field => translation key
     * @param array<string, mixed>|null $page null for a new one
     */
    private function formPage(array $input, array $errors = [], ?array $page = null): string
    {
        if ($errors !== []) {
            http_response_code(422);
        }
        $names = array_column($this->monitors->all(), 'name', 'id');

        return $this->view->render('status-pages/form', [
            'input' => $input,
            'errors' => $errors,
            'page' => $page,
            'messages' => $page === null ? [] : $this->messages->ofPage($page['id'], 0, self::SHOWN_MESSAGES),
            // The monitors of the page come first and in its order.
            'monitorNames' => array_replace(array_intersect_key($input['monitors'], $names), $names),
            'address' => $page === null ? null : $this->baseUrl . relativeUrl("/status/{$page['slug']}"),
            'badgeAddress' => $page === null ? null : $this->baseUrl . relativeUrl("/status/{$page['slug']}/badge"),
            'languages' => InstallForm::LANGUAGES,
            'timezones' => DateTimeZone::listIdentifiers(),
            'notice' => self::notice(),
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{slug: string, title: string, locale: string, timezone: string, is_indexed: int}
     */
    private static function values(array $input): array
    {
        return [
            'slug' => $input['slug'],
            'title' => $input['title'],
            'locale' => $input['locale'],
            'timezone' => $input['timezone'],
            'is_indexed' => (int) $input['is_indexed'],
        ];
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function page(array $params): array
    {
        $ids = ChannelForm::ids([$params['id']]);

        return ($ids === [] ? null : $this->pages->find($ids[0])) ?? throw new HttpException(404);
    }

    private static function notice(): ?string
    {
        $notice = $_GET['notice'] ?? null;

        return in_array($notice, self::NOTICES, true) ? $notice : null;
    }
}
