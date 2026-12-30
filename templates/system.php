<?php

declare(strict_types=1);

$title = t('system.title');
$minutes = $cron->intervalMinutes();
$interval = match ($minutes) {
    null => t('system.interval_unknown'),
    1 => t('system.interval_one'),
    default => t('system.interval_other', ['minutes' => $minutes]),
};
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
    </header>

    <section class="page__section" aria-labelledby="cron-title">
        <h2 id="cron-title"><?= e(t('system.cron_title')) ?></h2>
        <?php if ($cron->state === 'running'): ?>
        <p class="alert is-up"><?= $view->partial('icons/check') ?><span><?= e(t('cron.running')) ?></span></p>
        <?php endif; ?>
        <?= $view->partial('cron-warning', ['cron' => $cron, 'isTooSlow' => $isCronTooSlow, 'hasLink' => false]) ?>
        <?php if ($cron->lastRunAt !== null): ?>
        <?= $view->partial('facts', ['facts' => [
            t('system.last_run') => formatTime($cron->lastRunAt),
            t('system.interval') => $interval,
        ]]) ?>
        <?php endif; ?>
    </section>

    <section class="page__section" aria-labelledby="setup-title">
        <h2 id="setup-title"><?= e(t('system.setup_title')) ?></h2>
        <p><?= e(t('system.setup_text')) ?></p>
        <?= $view->partial('cron-setup', ['cronCommand' => $cronCommand, 'cronUrl' => $cronUrl]) ?>
    </section>

    <?php if ($runs !== []): ?>
    <section class="page__section" aria-labelledby="runs-title">
        <h2 id="runs-title"><?= e(t('system.runs_title')) ?></h2>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="runs-title">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('system.started_at')) ?></th>
                        <th scope="col"><?= e(t('system.source')) ?></th>
                        <th scope="col"><?= e(t('system.duration')) ?></th>
                        <th scope="col"><?= e(t('system.checked')) ?></th>
                        <th scope="col"><?= e(t('system.remaining')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($runs as $run): ?>
                    <tr>
                        <td><?= e(formatTime($run['started_at'])) ?></td>
                        <td><?= e(t("system.source_{$run['source']}")) ?></td>
                        <?php if ($run['duration_ms'] === null): ?>
                        <td colspan="3"><?= e(t('system.unfinished')) ?></td>
                        <?php else: ?>
                        <td><?= e(t('system.seconds', ['count' => formatNumber($run['duration_ms'] / 1000, 1)])) ?></td>
                        <td><?= e($run['checked']) ?></td>
                        <td><?= e($run['remaining']) ?></td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
</div>
