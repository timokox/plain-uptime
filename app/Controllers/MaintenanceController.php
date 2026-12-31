<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\View;
use App\Maintenance\MaintenanceForm;
use App\Maintenance\Schedule;
use App\Notify\ChannelForm;
use App\Repos\MaintenanceRepo;
use App\Repos\MonitorRepo;
use App\Repos\StatusPageRepo;
use App\Status\PageCache;
use App\Status\StatusReport;
use DateTimeZone;

/** Pages to list, create, change and delete maintenance windows. */
final class MaintenanceController
{
    private const array NOTICES = ['created', 'changed', 'deleted'];

    /** @param array<string, mixed> $user the logged-in user */
    public function __construct(
        private readonly View $view,
        private readonly MaintenanceRepo $windows,
        private readonly MonitorRepo $monitors,
        private readonly StatusPageRepo $pages,
        private readonly PageCache $cache,
        private readonly array $user,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function index(array $params): string
    {
        $windows = array_map(
            fn (array $window): array => [...$window, 'next' => new Schedule($window)->next($this->now)],
            $this->windows->all(),
        );
        // The next one first, those that are over last.
        usort($windows, static fn (array $a, array $b): int => ($a['next']['start'] ?? PHP_INT_MAX) <=> ($b['next']['start'] ?? PHP_INT_MAX));

        return $this->view->render('maintenance/index', [
            'windows' => $windows,
            'hasMonitors' => $this->monitors->all() !== [],
            'now' => $this->now,
            'notice' => self::notice(),
        ]);
    }

    /** @param array<string, string> $params */
    public function showNew(array $params): string
    {
        return $this->formPage(MaintenanceForm::defaults($this->user['timezone'], $this->now));
    }

    /** @param array<string, string> $params */
    public function create(array $params): string
    {
        return $this->save(null);
    }

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $window = $this->window($params);

        return $this->formPage(MaintenanceForm::fromWindow($window), [], $window);
    }

    /** @param array<string, string> $params */
    public function update(array $params): string
    {
        return $this->save($this->window($params));
    }

    /** @param array<string, string> $params */
    public function showDelete(array $params): string
    {
        return $this->view->render('maintenance/delete', ['window' => $this->window($params)]);
    }

    /** @param array<string, string> $params */
    public function delete(array $params): string
    {
        $this->windows->delete($this->window($params)['id']);
        $this->forgetPages();

        return redirect(url('/maintenance', ['notice' => 'deleted']));
    }

    /** @param array<string, mixed>|null $window null for a new one */
    private function save(?array $window): string
    {
        ['input' => $input, 'errors' => $errors, 'values' => $values] = MaintenanceForm::validate(
            $_POST,
            array_column($this->monitors->all(), 'id'),
            $this->groups($window),
            $this->now,
        );
        if ($errors !== []) {
            return $this->formPage($input, $errors, $window);
        }
        if ($window === null) {
            $this->windows->create($values, $input['monitors'], $input['groups'], $this->now);
        } else {
            $this->windows->update($window['id'], $values, $input['monitors'], $input['groups']);
        }
        $this->forgetPages();

        return redirect(url('/maintenance', ['notice' => $window === null ? 'created' : 'changed']));
    }

    /**
     * @param array<string, mixed> $input see MaintenanceForm
     * @param array<string, string> $errors field => translation key
     * @param array<string, mixed>|null $window null for a new one
     */
    private function formPage(array $input, array $errors = [], ?array $window = null): string
    {
        if ($errors !== []) {
            http_response_code(422);
        }

        return $this->view->render('maintenance/form', [
            'input' => $input,
            'errors' => $errors,
            'window' => $window,
            'monitors' => array_column($this->monitors->all(), 'name', 'id'),
            'groups' => $this->groups($window),
            'emptyGroups' => array_values(array_diff($window['groups'] ?? [], $this->monitors->groups())),
            'repetitions' => Schedule::REPETITIONS,
            'maxDuration' => Schedule::MAX_DURATION_MINUTES,
            'announcedDays' => StatusReport::ANNOUNCED_DAYS,
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    /**
     * Those of the window as well, although they may have no monitors any more.
     *
     * @param array<string, mixed>|null $window
     * @return list<string>
     */
    private function groups(?array $window): array
    {
        return array_values(array_unique([...$this->monitors->groups(), ...($window['groups'] ?? [])]));
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function window(array $params): array
    {
        $ids = ChannelForm::ids([$params['id']]);

        return ($ids === [] ? null : $this->windows->find($ids[0])) ?? throw new HttpException(404);
    }

    /** The copies are invalid already, this only removes the files. */
    private function forgetPages(): void
    {
        foreach ($this->pages->all() as $page) {
            $this->cache->forget($page['id']);
        }
    }

    private static function notice(): ?string
    {
        $notice = $_GET['notice'] ?? null;

        return in_array($notice, self::NOTICES, true) ? $notice : null;
    }
}
