<?php

declare(strict_types=1);

$title = t('overview.title');
$data = compact(
    'counts', 'total', 'groups', 'shown', 'filter', 'maintenance', 'ongoing', 'brokenChannels', 'history', 'day', 'month', 'cron', 'isCronTooSlow', 'now',
);
?>
<div class="stack" <?php if ($total > 0): ?>data-module="auto-refresh" data-url="<?= e(url('/', $filter->query(['part' => 'status']))) ?>"<?php endif; ?>>
    <?php if ($notice !== null): ?>
    <?= $view->partial('alert', ['kind' => 'up', 'text' => t("monitors.notice.$notice")]) ?>
    <?php endif; ?>

    <?php if ($total === 0): ?>
    <div class="box empty">
        <h1><?= e(t('overview.headline.empty')) ?></h1>
        <p class="muted"><?= e(t('overview.empty_text')) ?></p>
        <a class="button" href="<?= e(url('/monitors/new')) ?>"><?= e(t('monitors.create')) ?></a>
    </div>
    <?= $view->partial('cron-warning', ['cron' => $cron, 'isTooSlow' => false, 'hasLink' => true]) ?>
    <?php else: ?>
    <header class="head">
        <?= $view->partial('overview/headline', $data) ?>
        <a class="button" href="<?= e(url('/monitors/new')) ?>"><?= e(t('monitors.create')) ?></a>
    </header>

    <?= $view->partial('overview/alerts', $data) ?>

    <div class="tools">
        <?= $view->partial('overview/states', $data) ?>
        <form class="tools__search" method="get" action="<?= e(url('/')) ?>" role="search">
            <?php if ($filter->state !== ''): ?>
            <input type="hidden" name="state" value="<?= e($filter->state) ?>">
            <?php endif; ?>
            <?php if ($groups !== []): ?>
            <label class="visually-hidden" for="group"><?= e(t('monitors.field.group')) ?></label>
            <select class="field__input" id="group" name="group">
                <option value=""><?= e(t('overview.all_groups')) ?></option>
                <?php foreach ($groups as $group): ?>
                <option value="<?= e($group) ?>"<?php if ($group === $filter->group): ?> selected<?php endif; ?>><?= e($group) ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <label class="visually-hidden" for="q"><?= e(t('overview.search')) ?></label>
            <input class="field__input" id="q" name="q" type="search" value="<?= e($filter->search) ?>" placeholder="<?= e(t('overview.search')) ?>" autocapitalize="none" spellcheck="false">
            <button class="button is-secondary" type="submit"><?= e(t('overview.submit')) ?></button>
        </form>
    </div>

    <?= $view->partial('overview/board', $data) ?>
    <?php endif; ?>
</div>
