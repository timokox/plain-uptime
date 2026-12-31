<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Checks\CronStatus;
use App\Checks\MonitorFilter;
use App\Core\View;
use App\Maintenance\Maintenance;
use App\Repos\ChannelRepo;
use App\Repos\CronRunRepo;
use App\Repos\IncidentRepo;
use App\Repos\MonitorRepo;
use App\Stats\Statistics;

/** The start page: what is down right now, and all monitors on one time axis. */
final class OverviewController
{
    public function __construct(
        private readonly View $view,
        private readonly MonitorRepo $monitors,
        private readonly IncidentRepo $incidents,
        private readonly ChannelRepo $channels,
        private readonly CronRunRepo $runs,
        private readonly Statistics $statistics,
        private readonly Maintenance $maintenance,
        private readonly int $now,
    ) {}

    /** @param array<string, string> $params */
    public function index(array $params): string
    {
        $data = $this->data(MonitorFilter::fromQuery($_GET));
        if (($_GET['part'] ?? null) !== 'status') {
            return $this->view->render('overview', $data + [
                'notice' => ($_GET['notice'] ?? null) === 'deleted' ? 'deleted' : null,
            ]);
        }

        // Asked for by auto-refresh.js again and again.
        $html = $this->view->partial('overview-status', $data);
        $tag = '"' . hash('sha256', $html) . '"';
        header('Cache-Control: private, no-cache');
        header('ETag: ' . $tag);
        // Servers that compress the answer may have changed the tag to a weak one or added a suffix.
        if (str_contains($_SERVER['HTTP_IF_NONE_MATCH'] ?? '', trim($tag, '"'))) {
            http_response_code(304);
            return '';
        }

        return $html;
    }

    /** @return array<string, mixed> */
    private function data(MonitorFilter $filter): array
    {
        $maintenance = $this->maintenance->current($this->now);
        $all = array_map(static fn (array $monitor): array => [
            ...$monitor,
            'state' => Maintenance::shownState($monitor['state'], $maintenance[$monitor['id']] ?? null),
        ], $this->monitors->all());
        $cron = CronStatus::fromRuns($this->runs->latest(CronStatus::RUNS), $this->now);
        $groups = array_values(array_unique(array_column($all, 'group_name')));
        // Monitors without a group come last.
        usort($groups, static fn (string $a, string $b): int => [$a === '', mb_strtolower($a)] <=> [$b === '', mb_strtolower($b)]);
        $shown = [];
        foreach ($groups as $group) {
            $shown[$group] = array_filter($filter->apply($all), static fn (array $monitor): bool => $monitor['group_name'] === $group);
        }

        return [
            'counts' => array_count_values(array_column($all, 'state')),
            'total' => count($all),
            'groups' => array_values(array_filter($groups, static fn (string $group): bool => $group !== '')),
            'shown' => array_filter($shown),
            'filter' => $filter,
            'maintenance' => $maintenance,
            'ongoing' => $this->incidents->ongoing($this->now),
            'brokenChannels' => array_filter(
                $this->channels->all(),
                static fn (array $channel): bool => $channel['is_enabled'] === 1 && $channel['error'] !== null,
            ),
            'now' => $this->now,
            'history' => $this->statistics->history($this->now),
            'day' => $this->statistics->totals(1, $this->now),
            'month' => $this->statistics->totals(30, $this->now),
            'cron' => $cron,
            'isCronTooSlow' => $cron->isTooSlowFor($this->monitors->shortestInterval()),
        ];
    }
}
