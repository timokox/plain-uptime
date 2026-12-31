<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Checks\Credentials;
use App\Checks\CredentialStore;
use App\Checks\HttpSettings;
use App\Checks\ManualCheck;
use App\Checks\MonitorForm;
use App\Checks\MonitorLifecycle;
use App\Core\HttpException;
use App\Core\View;
use App\Notify\ChannelForm;
use App\Repos\ChannelRepo;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Stats\Statistics;
use App\Stats\Totals;

/** Pages to show, create, change, pause and delete monitors. */
final class MonitorController
{
    private const int SHOWN_RESULTS = 20;
    private const int SHOWN_INCIDENTS = 10;
    private const array NOTICES = ['created', 'changed', 'paused', 'resumed'];

    public function __construct(
        private readonly View $view,
        private readonly MonitorRepo $monitors,
        private readonly IncidentRepo $incidents,
        private readonly MonitorLifecycle $lifecycle,
        private readonly ChannelRepo $channels,
        private readonly CredentialStore $credentials,
        private readonly MonitorForm $form,
        private readonly ManualCheck $manualCheck,
        private readonly Statistics $statistics,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function show(array $params): string
    {
        $monitor = $this->monitor($params);
        $credentials = $this->credentials->read($monitor);

        return $this->view->render('monitors/show', [
            'monitor' => $monitor,
            'hasLogin' => $credentials?->username !== null,
            'headerNames' => array_keys($credentials->headers ?? []),
            'isUnreadable' => $credentials === null,
            ...$this->statistics($monitor['id']),
            'channels' => $this->channels->ofMonitor($monitor['id']),
            'incidents' => $this->incidents->ofMonitor($monitor['id'], $this->now, self::SHOWN_INCIDENTS),
            'latest' => $this->monitors->latestResults($monitor['id'], self::SHOWN_RESULTS),
            'notice' => self::notice(),
            'check' => $this->manualCheck->takeResult($monitor['id']),
            'now' => $this->now,
        ]);
    }

    /** @param array<string, string> $params */
    public function showNew(array $params): string
    {
        $defaults = array_filter($this->channels->all(), static fn (array $channel): bool => $channel['is_default'] === 1);

        return $this->formPage(MonitorForm::defaults(), array_column($defaults, 'id'));
    }

    /** @param array<string, string> $params */
    public function create(array $params): string
    {
        ['input' => $input, 'errors' => $errors, 'credentials' => $credentials] = $this->form->validate($_POST);
        if ($errors !== []) {
            return $this->formPage($input, ChannelForm::ids($_POST['channels'] ?? null), $errors);
        }

        $values = MonitorForm::toValues($input, $this->credentials->encrypt($credentials));
        // Due at once: with a long interval the first result could otherwise take hours.
        $id = $this->monitors->create(MonitorRepo::TYPE_HTTP, $values, $this->now, $this->now);
        $this->channels->setForMonitor($id, $this->channelIds());

        return redirect(url("/monitors/{$id}", ['notice' => 'created']));
    }

    /** @param array<string, string> $params */
    public function showEdit(array $params): string
    {
        $monitor = $this->monitor($params);
        $stored = $this->credentials->read($monitor);

        return $this->formPage(
            MonitorForm::fromMonitor($monitor, $stored ?? new Credentials()),
            array_column($this->channels->ofMonitor($monitor['id']), 'id'),
            [],
            $monitor,
            $stored,
        );
    }

    /** @param array<string, string> $params */
    public function update(array $params): string
    {
        $monitor = $this->monitor($params);
        $stored = $this->credentials->read($monitor);
        ['input' => $input, 'errors' => $errors, 'credentials' => $credentials] = $this->form->validate(
            $_POST,
            $stored ?? new Credentials(),
            $monitor['target'],
        );
        if ($errors !== []) {
            return $this->formPage($input, ChannelForm::ids($_POST['channels'] ?? null), $errors, $monitor, $stored);
        }

        $values = MonitorForm::toValues($input, $this->credentials->encrypt($credentials));
        $this->lifecycle->update($monitor, $values, $this->now);
        $this->channels->setForMonitor($monitor['id'], $this->channelIds());

        return redirect(url("/monitors/{$monitor['id']}", ['notice' => 'changed']));
    }

    /** @param array<string, string> $params */
    public function pause(array $params): string
    {
        $id = $this->monitor($params)['id'];
        $this->lifecycle->pause($id, $this->now);

        return redirect(url("/monitors/{$id}", ['notice' => 'paused']));
    }

    /** @param array<string, string> $params */
    public function resume(array $params): string
    {
        $id = $this->monitor($params)['id'];
        $this->monitors->resume($id, $this->now);

        return redirect(url("/monitors/{$id}", ['notice' => 'resumed']));
    }

    /** @param array<string, string> $params */
    public function showDelete(array $params): string
    {
        return $this->view->render('monitors/delete', ['monitor' => $this->monitor($params)]);
    }

    /** @param array<string, string> $params */
    public function delete(array $params): string
    {
        $this->monitors->delete($this->monitor($params)['id']);

        return redirect(url('/', ['notice' => 'deleted']));
    }

    /** @param array<string, string> $params */
    public function check(array $params): string
    {
        $monitor = $this->monitor($params);
        $result = $this->manualCheck->run($monitor);
        $this->lifecycle->record($monitor, $result, $this->now, $this->now, isManual: true);

        return redirect(url("/monitors/{$monitor['id']}"));
    }

    /**
     * @param array<string, mixed> $input see MonitorForm
     * @param list<int> $channelIds selected channels
     * @param array<string, string> $errors field => translation key
     * @param array<string, mixed>|null $monitor null for a new one
     * @param Credentials|null $stored null when there is no monitor yet or they cannot be read
     */
    private function formPage(
        array $input,
        array $channelIds,
        array $errors = [],
        ?array $monitor = null,
        ?Credentials $stored = null,
    ): string {
        if ($errors !== []) {
            http_response_code(422);
        }

        return $this->view->render('monitors/form', [
            'input' => $input,
            'errors' => $errors,
            'monitor' => $monitor,
            'channels' => array_column($this->channels->all(), 'name', 'id'),
            'channelIds' => $channelIds,
            'hasLogin' => $stored?->username !== null,
            'storedHeaders' => array_map(
                static fn (int|string $name): string => strtolower((string) $name),
                array_keys($stored->headers ?? []),
            ),
            'isUnreadable' => $monitor !== null && $stored === null,
            'methods' => HttpSettings::METHODS,
            'groups' => $this->monitors->groups(),
            'intervals' => MonitorForm::INTERVALS,
            'reminders' => MonitorForm::REMINDERS,
        ]);
    }

    /** @return array<string, mixed> figures and chart for the chosen period */
    private function statistics(int $monitorId): array
    {
        $isPeriod = in_array($_GET['days'] ?? null, array_map(strval(...), Statistics::PERIODS), true);
        $days = $isPeriod ? (int) $_GET['days'] : Statistics::PERIODS[0];
        $outages = $this->incidents->during($monitorId, Statistics::periodStart($days, $this->now), $this->now);

        return [
            'days' => $days,
            'periods' => Statistics::PERIODS,
            'totals' => $this->statistics->totals($days, $this->now, $monitorId)[$monitorId] ?? new Totals(),
            'outages' => $outages,
            'downSeconds' => array_sum(array_column($outages, 'ended_at')) - array_sum(array_column($outages, 'started_at')),
            'chart' => $this->statistics->responseTimes($monitorId, $days, $this->now),
        ];
    }

    /**
     * Leaves out channels that were deleted while the form was open.
     *
     * @return list<int>
     */
    private function channelIds(): array
    {
        $selected = ChannelForm::ids($_POST['channels'] ?? null);

        return array_values(array_intersect(array_column($this->channels->all(), 'id'), $selected));
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function monitor(array $params): array
    {
        // Longer numbers do not fit into an integer.
        $isId = preg_match('/\A[1-9][0-9]{0,17}\z/', $params['id']) === 1;

        return ($isId ? $this->monitors->find((int) $params['id']) : null) ?? throw new HttpException(404);
    }

    private static function notice(): ?string
    {
        $notice = $_GET['notice'] ?? null;

        return in_array($notice, self::NOTICES, true) ? $notice : null;
    }
}
