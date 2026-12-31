<?php

declare(strict_types=1);

?>
<div class="stack" id="overview-alerts" data-live>
    <?php if ($ongoing !== []): ?>
    <section class="outages" aria-labelledby="ongoing-title">
        <h2 class="visually-hidden" id="ongoing-title"><?= e(t('overview.ongoing')) ?></h2>
        <ul>
            <?php foreach ($ongoing as $incident): ?>
            <li class="outages__item">
                <div class="outages__what">
                    <a href="<?= e(url("/monitors/{$incident['monitor_id']}")) ?>"><?= e($incident['monitor_name']) ?></a>
                    <span><?= e(t("check.error.{$incident['cause']}")) ?><?php if ($incident['detail'] !== null): ?> <span class="muted"><?= e($incident['detail']) ?></span><?php endif; ?></span>
                    <?php if (isset($maintenance[$incident['monitor_id']])): ?>
                    <span class="muted"><?= e(t('maintenance.during_until', ['time' => formatTimeFrom($now, $maintenance[$incident['monitor_id']])])) ?></span>
                    <?php endif; ?>
                </div>
                <p class="outages__since"><b><?= e(formatDuration($incident['duration_seconds'])) ?></b> <span class="small"><?= e(t('overview.since', ['time' => formatTime($incident['started_at'])])) ?></span></p>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>
    <?php if ($total > 0): ?>
    <?= $view->partial('cron-warning', ['cron' => $cron, 'isTooSlow' => $isCronTooSlow, 'hasLink' => true]) ?>
    <?php endif; ?>
    <?php foreach ($brokenChannels as $channel): ?>
    <?= $view->partial('alert', [
        'kind' => 'warning',
        'text' => t('overview.broken_channel', ['name' => $channel['name']]),
        'link' => [url("/channels/{$channel['id']}") => t('overview.open_channel')],
    ]) ?>
    <?php endforeach; ?>
</div>
