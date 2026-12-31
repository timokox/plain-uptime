<?php

declare(strict_types=1);

use App\Core\Config;
use App\Maintenance\Maintenance;

$title = $monitor['name'];
$address = "/monitors/{$monitor['id']}";
$settings = $monitor['settings'];
$state = $monitor['state'];
$isPaused = $state === 'paused';
$shownState = Maintenance::shownState($state, $maintenanceEnd);
$maintenanceTime = $maintenanceEnd === null ? null : ['time' => formatTimeFrom($now, $maintenanceEnd)];
$milliseconds = static fn (?int $count): string => $count === null ? '–' : t('check.milliseconds', ['count' => $count]);
$isPassive = $heartbeatUrl !== null;
$yesNo = static fn (bool $is): string => t($is ? 'monitors.yes' : 'monitors.no');

$isWarning = isset($settings['warn_days']);
$expiresAt = $monitor['expires_at'];
$isExpiringSoon = $isWarning && $expiresAt !== null && $expiresAt > $now && $expiresAt - $now <= $settings['warn_days'] * 86_400;
$expiry = match (true) {
    $expiresAt !== null => formatTime($expiresAt),
    // A successful check always finds the date, unless curl cannot tell it.
    $isWarning && $state === 'up' => t('monitors.expires_unknown'),
    default => '',
};

$facts = [
    t('monitors.target') => $monitor['target'],
    t('monitors.type_label') => t("monitors.type.{$monitor['type']}"),
    t('monitors.expires') => $expiry,
    t('monitors.field.warn_days') => $settings['warn_days'] ?? '',
    t('monitors.field.record_type') => $settings['record_type'] ?? '',
    t('monitors.field.expected') => implode(', ', $settings['expected'] ?? []),
    t('monitors.field.keyword') => $settings['keyword'] ?? '',
    t('monitors.field.keyword_mode') => isset($settings['keyword_mode']) ? t("monitors.keyword_mode.{$settings['keyword_mode']}") : '',
    t('monitors.field.is_case_sensitive') => isset($settings['is_case_sensitive']) ? $yesNo($settings['is_case_sensitive']) : '',
    t('monitors.field.interval') => t("monitors.interval.{$monitor['interval_seconds']}"),
    t('monitors.field.grace') => isset($settings['grace_seconds']) ? t("monitors.interval.{$settings['grace_seconds']}") : '',
    t('monitors.last_ping') => match (true) {
        !$isPassive => '',
        $monitor['last_ping_at'] === null => t('monitors.no_ping'),
        default => formatTime($monitor['last_ping_at']),
    },
    t('monitors.rule.label') => $isPassive ? '' : t($monitor['confirm_failures'] === 1 ? 'monitors.rule.one' : 'monitors.rule.other', ['count' => $monitor['confirm_failures']]),
    t('monitors.field.group') => $monitor['group_name'],
    t('monitors.field.method') => $settings['method'] ?? '',
    t('monitors.field.expected_statuses') => $settings['expected_statuses'] ?? '',
    t('monitors.field.timeout') => $hasTimeout ? $monitor['timeout_seconds'] : '',
    t('monitors.field.redirects') => isset($settings['is_following_redirects']) ? $yesNo($settings['is_following_redirects']) : '',
    t('monitors.field.login') => $hasLogin ? t('monitors.stored') : '',
    t('monitors.field.headers') => implode(', ', $headerNames),
];
$facts = array_filter($facts, static fn (string|int $text): bool => $text !== '');
$activeChannels = array_filter($channels, static fn (array $channel): bool => $channel['is_enabled'] === 1);

$results = $check === null ? [] : array_filter([
    t('check.reason') => $check->error === null ? null : t("check.error.{$check->error}"),
    t('check.detail') => $check->detail,
    t('check.status_code') => $check->statusCode,
    t('check.response_time') => $check->responseMs === null ? null : $milliseconds($check->responseMs),
    t('check.connect_time') => $check->connectMs === null ? null : $milliseconds($check->connectMs),
    t('check.tls_time') => $check->tlsMs === null ? null : $milliseconds($check->tlsMs),
], static fn (string|int|null $value): bool => $value !== null);

$uptime = $totals->uptime();
$figures = [
    t('stats.uptime') => $uptime === null ? '–' : t('stats.percent', ['number' => formatNumber($uptime, 2)]),
    t('stats.outages') => $outages === [] ? '0' : t('stats.outages_value', ['count' => count($outages), 'duration' => formatDuration($downSeconds)]),
    // Nothing is measured when others call.
    ...($isPassive ? [] : [
        t('stats.average') => $milliseconds($totals->averageMs()),
        t('stats.range') => $totals->minMs === null ? '–' : t('stats.from_to', ['min' => $totals->minMs, 'max' => $totals->maxMs]),
    ]),
];
$chartData = json_encode([
    ...$chart,
    'outages' => array_map(static fn (array $outage): array => [$outage['started_at'], $outage['ended_at']], $outages),
    'days' => $days,
    'locale' => t('meta.lang'),
    'timezone' => Config::get('timezone'),
    'texts' => ['time' => t('monitors.checked_at'), 'value' => t('check.response_time')],
], JSON_THROW_ON_ERROR);
?>
<div class="stack">
    <header class="head">
        <div class="head__text">
            <p class="small"><a href="<?= e(url('/')) ?>"><?= e(t('monitors.back')) ?></a></p>
            <h1><?= e($title) ?></h1>
        </div>
        <div class="actions">
            <?php if (!$isPassive): ?>
            <form method="post" action="<?= e(url("$address/check")) ?>">
                <?= $view->partial('csrf') ?>
                <button class="button" type="submit"><?= e(t('check.now')) ?></button>
            </form>
            <?php endif; ?>
            <form method="post" action="<?= e(url($address . ($isPaused ? '/resume' : '/pause'))) ?>">
                <?= $view->partial('csrf') ?>
                <button class="button is-secondary" type="submit"><?= e(t($isPaused ? 'monitors.resume' : 'monitors.pause')) ?></button>
            </form>
            <a class="button is-secondary" href="<?= e(url("$address/edit")) ?>"><?= e(t('monitors.edit')) ?></a>
        </div>
    </header>

    <?php if ($notice !== null): ?>
    <?= $view->partial('alert', ['kind' => 'up', 'text' => t("monitors.notice.$notice")]) ?>
    <?php endif; ?>
    <?php if ($isUnreadable): ?>
    <?= $view->partial('alert', ['kind' => 'error', 'text' => t('monitors.unreadable')]) ?>
    <?php endif; ?>

    <?php if ($isExpiringSoon): ?>
    <?= $view->partial('alert', ['kind' => 'warning', 'text' => t('monitors.expires_soon', ['time' => formatTime($expiresAt), 'duration' => formatDuration($expiresAt - $now)])]) ?>
    <?php endif; ?>

    <div class="band is-<?= e($shownState) ?>">
        <?= $view->partial('state', ['state' => $shownState]) ?>
        <?php if ($shownState === 'maintenance'): ?>
        <span><?= e(t('maintenance.until', $maintenanceTime)) ?></span>
        <span><?= e(t('maintenance.effect')) ?></span>
        <?php elseif ($state === 'pending'): ?>
        <span><?= e(t($isPassive ? 'monitors.pending_heartbeat' : 'monitors.pending_hint')) ?></span>
        <?php else: ?>
        <span><?= e(t('monitors.since', ['duration' => formatDuration($now - $monitor['state_changed_at']), 'time' => formatTime($monitor['state_changed_at'])])) ?></span>
        <?php endif; ?>
        <?php if ($state === 'down' && $incidents !== [] && $incidents[0]['ended_at'] === null): ?>
        <span><?= e(t("check.error.{$incidents[0]['cause']}")) ?></span>
        <?php endif; ?>
        <?php if ($state === 'down' && $maintenanceTime !== null): ?>
        <span><?= e(t('maintenance.during_until', $maintenanceTime)) ?></span>
        <?php endif; ?>
    </div>

    <?php if ($check !== null): ?>
    <section class="box" aria-labelledby="result-title">
        <div class="box__head">
            <h2 id="result-title"><?= e(t('check.title')) ?></h2>
            <span role="status"><?= $view->partial('outcome', ['isOk' => $check->isOk]) ?></span>
        </div>
        <?php if ($results !== []): ?>
        <?= $view->partial('facts', ['facts' => $results]) ?>
        <?php endif; ?>
        <p class="box__foot small muted"><?= e(t('check.hint')) ?></p>
    </section>
    <?php endif; ?>

    <?php if ($isPassive): ?>
    <section class="box" aria-labelledby="heartbeat-title">
        <div class="box__head"><h2 id="heartbeat-title"><?= e(t('monitors.heartbeat.title')) ?></h2></div>
        <div class="box__body stack">
            <p><?= e(t('monitors.heartbeat.text')) ?></p>
            <pre class="code"><code><?= e($heartbeatUrl) ?></code></pre>
            <p class="small muted"><?= e(t('monitors.heartbeat.example')) ?></p>
            <pre class="code"><code><?= e("/path/to/backup.sh && curl -fsS -m 10 --retry 3 '$heartbeatUrl'") ?></code></pre>
            <p class="small muted"><?= e(t('monitors.heartbeat.secret')) ?></p>
        </div>
    </section>
    <?php endif; ?>

    <div class="columns">
        <div class="stack">
            <section class="box" id="period" aria-labelledby="stats-title">
                <div class="box__head">
                    <h2 id="stats-title"><?= e(t('stats.title')) ?></h2>
                    <nav class="choice" aria-label="<?= e(t('stats.period')) ?>">
                        <?php foreach ($periods as $period): ?>
                        <a href="<?= e(url($address, ['days' => $period])) ?>"<?php if ($period === $days): ?> aria-current="true"<?php endif; ?>><?= e(t("stats.days.$period")) ?></a>
                        <?php endforeach; ?>
                    </nav>
                </div>
                <dl class="figures">
                    <?php foreach ($figures as $label => $text): ?>
                    <div<?php if ($label === array_key_first($figures)): ?> class="is-main"<?php endif; ?>>
                        <dt><?= e($label) ?></dt>
                        <dd><?= e($text) ?></dd>
                    </div>
                    <?php endforeach; ?>
                </dl>
                <?php if ($totals->averageMs() !== null): ?>
                <div class="box__body">
                    <div class="chart" data-module="response-chart" data-chart="<?= e($chartData) ?>" role="img" aria-label="<?= e(t('stats.chart')) ?>">
                        <span class="chart__line" hidden></span><span class="chart__outage" hidden></span><span class="chart__text" hidden></span><span class="chart__grid" hidden></span>
                    </div>
                    <noscript><p class="muted"><?= e(t('stats.no_script')) ?></p></noscript>
                </div>
                <?php endif; ?>
                <p class="box__foot small muted"><?= e(t('stats.hint')) ?></p>
            </section>

            <section class="box" aria-labelledby="incidents-title">
                <div class="box__head"><h2 id="incidents-title"><?= e(t('incidents.latest_title')) ?></h2></div>
                <?php if ($incidents === []): ?>
                <p class="box__body muted"><?= e(t('incidents.empty')) ?></p>
                <?php else: ?>
                <?= $view->partial('incident-table', ['incidents' => $incidents, 'hasMonitor' => false, 'labelledBy' => 'incidents-title']) ?>
                <?php endif; ?>
            </section>

            <details class="box">
                <summary id="results-title"><?= e(t('monitors.results_title')) ?></summary>
                <?php if ($latest === []): ?>
                <p class="box__body muted"><?= e(t('monitors.no_results')) ?></p>
                <?php else: ?>
                <div class="table-scroll" tabindex="0" role="region" aria-labelledby="results-title">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col"><?= e(t('monitors.checked_at')) ?></th>
                                <th scope="col"><?= e(t('monitors.result')) ?></th>
                                <th class="is-number" scope="col"><?= e(t('check.status_code')) ?></th>
                                <th class="is-number" scope="col"><?= e(t('check.response_time')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($latest as $row): ?>
                            <tr>
                                <td><?= e(formatTime($row['checked_at'])) ?></td>
                                <td>
                                    <?= $view->partial('outcome', ['isOk' => $row['is_ok'] === 1]) ?>
                                    <?php if ($row['error'] !== null): ?>
                                    <span class="table__note"><?= e(t("check.error.{$row['error']}")) ?></span>
                                    <?php endif; ?>
                                    <?php if ($row['in_maintenance'] === 1): ?>
                                    <span class="table__note"><?= e(t('maintenance.during')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="is-number"><?= e($row['status_code'] ?? '–') ?></td>
                                <td class="is-number"><?= e($milliseconds($row['response_ms'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </details>
        </div>

        <aside class="stack">
            <section class="box" aria-labelledby="settings-title">
                <div class="box__head"><h2 id="settings-title"><?= e(t('monitors.settings_title')) ?></h2></div>
                <?= $view->partial('facts', ['facts' => $facts]) ?>
            </section>
            <section class="box" aria-labelledby="notified-title">
                <div class="box__head"><h2 id="notified-title"><?= e(t('monitors.notified_title')) ?></h2></div>
                <div class="box__body">
                    <?php if ($activeChannels === []): ?>
                    <p class="state is-warning"><?= $view->partial('icons/warning') ?><?= e(t('monitors.notified_none')) ?></p>
                    <a href="<?= e(url("$address/edit")) ?>#channels"><?= e(t('monitors.notified_choose')) ?></a>
                    <?php else: ?>
                    <ul>
                        <?php foreach ($activeChannels as $channel): ?>
                        <li><a href="<?= e(url("/channels/{$channel['id']}")) ?>"><?= e($channel['name']) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="small muted"><?= e($monitor['reminder_seconds'] === null
                        ? t('monitors.reminded_never')
                        : t('monitors.reminded', ['interval' => t("monitors.interval.{$monitor['reminder_seconds']}")])) ?></p>
                    <?php endif; ?>
                </div>
            </section>
        </aside>
    </div>
</div>
