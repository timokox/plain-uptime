<?php

declare(strict_types=1);

$title = t('monitors.title');
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <?php if ($notice !== null): ?>
        <p class="alert is-up" role="status"><?= $view->partial('icons/check') ?><span><?= e(t("monitors.notice.$notice")) ?></span></p>
        <?php endif; ?>
        <?= $view->partial('cron-warning', ['cron' => $cron, 'isTooSlow' => $isCronTooSlow, 'hasLink' => true]) ?>
        <p><a class="button" href="<?= e(url('/monitors/new')) ?>"><?= e(t('monitors.new')) ?></a></p>
    </header>

    <?php if ($monitors === []): ?>
    <p class="page__hint"><?= e(t('monitors.empty')) ?></p>
    <?php else: ?>
    <ul class="monitors">
        <?php foreach ($monitors as $monitor): ?>
        <li class="monitors__item">
            <a class="monitors__name" href="<?= e(url("/monitors/{$monitor['id']}")) ?>"><?= e($monitor['name']) ?></a>
            <?= $view->partial('state', ['state' => $monitor['state'], 'outcome' => $outcomes[$monitor['id']] ?? null]) ?>
            <span class="monitors__target"><?= e($monitor['target']) ?></span>
            <span class="monitors__interval"><?= e(t('monitors.every', ['interval' => t("monitors.interval.{$monitor['interval_seconds']}")])) ?></span>
            <?php if ($monitor['last_checked_at'] !== null): ?>
            <span class="monitors__last"><?= e(t('monitors.last_check', ['time' => formatTime($monitor['last_checked_at'])])) ?></span>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
