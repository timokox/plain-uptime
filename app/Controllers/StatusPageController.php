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
use App\Status\LogoStore;
use App\Status\PageCache;
use App\Status\StatusPageForm;
use DateTimeZone;
use SensitiveParameter;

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
        private readonly LogoStore $logos,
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
            'accent' => '',
            'monitors' => [],
        ]);
    }

    /** @param array<string, string> $params */
    public function create(array $params): string
    {
        return $this->save(null);
    }

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $page = $this->page($params);
        $rows = [];
        foreach ($this->pages->monitors($page['id']) as $index => $monitor) {
            $rows[$monitor['id']] = ['is_shown' => true, 'name' => $monitor['name'], 'position' => (string) ($index + 1)];
        }

        return $this->formPage([...$page, 'is_indexed' => $page['is_indexed'] === 1, 'accent' => $page['accent'] ?? '', 'monitors' => $rows], [], $page);
    }

    /** @param array<string, string> $params */
    public function update(array $params): string
    {
        return $this->save($this->page($params));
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
        $this->logos->delete($page['logo']);

        return redirect(url('/status-pages', ['notice' => 'deleted']));
    }

    /** @param array<string, mixed>|null $page null for a new one */
    private function save(?array $page): string
    {
        ['input' => $input, 'errors' => $errors, 'names' => $names, 'password' => $password] = StatusPageForm::validate(
            $_POST,
            array_column($this->monitors->all(), 'id'),
        );
        $upload = $_FILES['logo'] ?? null;
        $isLogoSent = LogoStore::isSent($upload);
        $logoError = $isLogoSent ? LogoStore::error($upload) : null;
        if ($logoError !== null) {
            $errors['logo'] = $logoError;
        }

        if ($errors === []) {
            $newLogo = $isLogoSent ? $this->logos->add($upload['tmp_name']) : null;
            $logo = $newLogo ?? ($input['is_logo_removed'] ? null : $page['logo'] ?? null);
            $values = self::values($input, $password, $page) + ['logo' => $logo];
            $id = $page === null
                ? $this->pages->create($values, $names, $this->now)
                : ($this->pages->update($page['id'], $values, $names) ? $page['id'] : null);
            if ($id !== null) {
                $this->cache->forget($id);
                if (($page['logo'] ?? null) !== $logo) {
                    $this->logos->delete($page['logo'] ?? null);
                }

                return redirect(url("/status-pages/{$id}", ['notice' => $page === null ? 'created' : 'changed']));
            }
            $this->logos->delete($newLogo);
            $errors = ['slug' => 'status_pages.error.slug_taken'];
        }
        if ($isLogoSent) {
            // Browsers do not keep the chosen file.
            $errors += ['logo' => 'status_pages.error.logo_again'];
        }

        return $this->formPage($input, $errors, $page);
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
            'logo' => $page === null ? null : $this->logos->find($page['logo']),
            'languages' => InstallForm::LANGUAGES,
            'timezones' => DateTimeZone::listIdentifiers(),
            'notice' => self::notice(),
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @param string $password empty to keep the stored one
     * @param array<string, mixed>|null $page
     * @return array<string, scalar|null> values for StatusPageRepo, except for the logo
     */
    private static function values(array $input, #[SensitiveParameter] string $password, ?array $page): array
    {
        return [
            'slug' => $input['slug'],
            'title' => $input['title'],
            'locale' => $input['locale'],
            'timezone' => $input['timezone'],
            'is_indexed' => (int) $input['is_indexed'],
            'accent' => $input['accent'] === '' ? null : $input['accent'],
            'password_hash' => match (true) {
                $password !== '' => password_hash($password, PASSWORD_DEFAULT),
                $input['is_password_removed'] => null,
                default => $page['password_hash'] ?? null,
            },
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
