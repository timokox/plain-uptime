<?php

declare(strict_types=1);

$title = $monitor['name'];
$address = "/monitors/{$monitor['id']}";
$settings = $monitor['settings'];
$isPaused = $monitor['state'] === 'paused';
$facts = [
    t('monitors.field.url') => $monitor['target'],
    t('monitors.field.method') => $settings['method'],
    t('monitors.field.interval') => t("monitors.interval.{$monitor['interval_seconds']}"),
    t('monitors.field.timeout') => $monitor['timeout_seconds'],
    t('monitors.field.confirm_failures') => $monitor['confirm_failures'],
    t('monitors.field.reminder') => t($monitor['reminder_seconds'] === null
        ? 'monitors.reminder_none' : "monitors.interval.{$monitor['reminder_seconds']}"),
    t('monitors.field.expected_statuses') => $settings['expected_statuses'],
    t('monitors.field.redirects') => t($settings['is_following_redirects'] ? 'monitors.yes' : 'monitors.no'),
];
$activeChannels = array_filter($channels, static fn (array $channel): bool => $channel['is_enabled'] === 1);
$facts[t('channels.title')] = $activeChannels === [] ? t('monitors.none') : implode(', ', array_column($activeChannels, 'name'));
if (!$isUnreadable) {
    $facts[t('monitors.field.login')] = t($hasLogin ? 'monitors.stored' : 'monitors.none');
    $facts[t('monitors.field.headers')] = $headerNames === [] ? t('monitors.none') : implode(', ', $headerNames);
}
$milliseconds = static fn (?int $count): ?string => $count === null ? null : t('check.milliseconds', ['count' => $count]);
$results = $check === null ? [] : array_filter([
    t('check.reason') => $check->error === null ? null : t("check.error.{$check->error}"),
    t('check.detail') => $check->detail,
    t('check.status_code') => $check->statusCode,
    t('check.response_time') => $milliseconds($check->responseMs),
    t('check.connect_time') => $milliseconds($check->connectMs),
    t('check.tls_time') => $milliseconds($check->tlsMs),
], static fn (string|int|null $value): bool => $value !== null);
?>
<div class="page">
    <header class="page__intro">
        <p><a href="<?= e(url('/monitors')) ?>"><?= e(t('monitors.back')) ?></a></p>
        <h1><?= e($title) ?></h1>
        <p><?= $view->partial('state', ['state' => $monitor['state']]) ?></p>
        <?php if ($monitor['state'] === 'pending'): ?>
        <p class="page__hint"><?= e(t('monitors.pending_hint')) ?></p>
        <?php endif; ?>
        <?php if ($notice !== null): ?>
        <p class="alert is-up" role="status"><?= $view->partial('icons/check') ?><span><?= e(t("monitors.notice.$notice")) ?></span></p>
        <?php endif; ?>
        <?php if ($isUnreadable): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('monitors.unreadable')) ?></span></p>
        <?php endif; ?>
    </header>

    <?php if ($check !== null): ?>
    <section class="page__section" aria-labelledby="result-title">
        <h2 id="result-title"><?= e(t('check.title')) ?></h2>
        <p class="alert<?php if ($check->isOk): ?> is-up<?php endif; ?>" role="status"><?= $view->partial($check->isOk ? 'icons/check' : 'icons/error') ?><span><?= e(t($check->isOk ? 'check.ok' : 'check.failed')) ?></span></p>
        <?php if ($results !== []): ?>
        <?= $view->partial('facts', ['facts' => $results]) ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="page__section" aria-labelledby="actions-title">
        <h2 id="actions-title"><?= e(t('monitors.actions')) ?></h2>
        <div class="actions">
            <form method="post" action="<?= e(url("$address/check")) ?>">
                <?= $view->partial('csrf') ?>
                <button class="button" type="submit"><?= e(t('check.now')) ?></button>
            </form>
            <a class="button is-secondary" href="<?= e(url("$address/edit")) ?>"><?= e(t('monitors.edit')) ?></a>
            <form method="post" action="<?= e(url($address . ($isPaused ? '/resume' : '/pause'))) ?>">
                <?= $view->partial('csrf') ?>
                <button class="button is-secondary" type="submit"><?= e(t($isPaused ? 'monitors.resume' : 'monitors.pause')) ?></button>
            </form>
            <a class="button is-secondary" href="<?= e(url("$address/delete")) ?>"><?= e(t('monitors.delete')) ?></a>
        </div>
        <p class="page__hint"><?= e(t('check.hint')) ?></p>
    </section>

    <section class="page__section" aria-labelledby="stats-title">
        <h2 id="stats-title"><?= e(t('stats.title')) ?></h2>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="stats-title">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('stats.period')) ?></th>
                        <th scope="col"><?= e(t('stats.uptime')) ?></th>
                        <th scope="col"><?= e(t('stats.average')) ?></th>
                        <th scope="col"><?= e(t('stats.range')) ?></th>
                        <th scope="col"><?= e(t('stats.checks')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($totals as $days => $total): ?>
                    <tr>
                        <th scope="row"><?= e(t("stats.days.$days")) ?></th>
                        <td><?= e($total->uptime() === null ? '–' : t('stats.percent', ['number' => formatNumber($total->uptime(), 2)])) ?></td>
                        <td><?= e($milliseconds($total->averageMs()) ?? '–') ?></td>
                        <td><?= e($total->minMs === null ? '–' : t('stats.from_to', ['min' => $total->minMs, 'max' => $total->maxMs])) ?></td>
                        <td><?= e($total->checks) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="page__hint"><?= e(t('stats.hint')) ?></p>
    </section>

    <section class="page__section" aria-labelledby="incidents-title">
        <h2 id="incidents-title"><?= e(t('incidents.latest_title')) ?></h2>
        <?php if ($incidents === []): ?>
        <p class="page__hint"><?= e(t('incidents.empty')) ?></p>
        <?php else: ?>
        <?= $view->partial('incident-table', ['incidents' => $incidents, 'hasMonitor' => false, 'labelledBy' => 'incidents-title']) ?>
        <?php endif; ?>
    </section>

    <section class="page__section" aria-labelledby="results-title">
        <h2 id="results-title"><?= e(t('monitors.results_title')) ?></h2>
        <?php if ($latest === []): ?>
        <p class="page__hint"><?= e(t('monitors.no_results')) ?></p>
        <?php else: ?>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="results-title">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('monitors.checked_at')) ?></th>
                        <th scope="col"><?= e(t('monitors.result')) ?></th>
                        <th scope="col"><?= e(t('check.status_code')) ?></th>
                        <th scope="col"><?= e(t('check.response_time')) ?></th>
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
                        </td>
                        <td><?= e($row['status_code'] ?? '–') ?></td>
                        <td><?= e($milliseconds($row['response_ms']) ?? '–') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>

    <section class="page__section" aria-labelledby="settings-title">
        <h2 id="settings-title"><?= e(t('monitors.settings_title')) ?></h2>
        <?= $view->partial('facts', ['facts' => $facts]) ?>
    </section>
</div>
