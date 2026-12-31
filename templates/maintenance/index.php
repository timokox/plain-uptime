<?php

declare(strict_types=1);

$title = t('maintenance.title');
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="head">
        <div class="head__text">
            <h1><?= e($title) ?></h1>
            <p class="muted"><?= e(t('maintenance.intro')) ?></p>
        </div>
        <?php if ($hasMonitors): ?>
        <a class="button" href="<?= e(url('/maintenance/new')) ?>"><?= e(t('maintenance.create')) ?></a>
        <?php endif; ?>
    </header>
    <?php if ($notice !== null): ?>
    <?= $view->partial('alert', ['kind' => 'up', 'text' => t("maintenance.notice.$notice")]) ?>
    <?php endif; ?>

    <section class="box" aria-labelledby="windows-title">
        <h2 class="visually-hidden" id="windows-title"><?= e($title) ?></h2>
        <?php if ($windows === []): ?>
        <p class="box__body"><?= e(t($hasMonitors ? 'maintenance.empty' : 'maintenance.no_monitors')) ?></p>
        <?php endif; ?>
        <?php foreach ($windows as $window): ?>
        <?php
        $next = $window['next'];
        $times = $next === null ? [] : ['start' => formatTime($next['start']), 'end' => formatTime($next['end'])];
        ?>
        <div class="entry">
            <div class="entry__text">
                <a href="<?= e(url("/maintenance/{$window['id']}")) ?>"><b><?= e($window['name']) ?></b></a>
                <?php if ($window['repetition'] !== 'once'): ?>
                <span class="small muted"><?= $view->partial('maintenance-rule', ['window' => $window]) ?></span>
                <?php endif; ?>
                <span class="small muted"><?= e(match (true) {
                    $next === null => t('maintenance.over', ['end' => formatTime($window['ends_at'])]),
                    $next['start'] <= $now => t('maintenance.running', $times),
                    default => t('maintenance.next', $times),
                }) ?></span>
                <?php if ($window['monitor_count'] > 0): ?>
                <span class="small muted"><?= e(t($window['monitor_count'] === 1 ? 'status_pages.monitors_one' : 'status_pages.monitors_other', ['count' => $window['monitor_count']])) ?></span>
                <?php endif; ?>
            </div>
            <?php if ($window['monitor_count'] === 0): ?>
            <span class="state is-warning"><?= $view->partial('icons/warning') ?><?= e(t('maintenance.unused')) ?></span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </section>
</div>
</div>
