<?php

declare(strict_types=1);

$title = t('status_pages.title');
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="head">
        <div class="head__text">
            <h1><?= e($title) ?></h1>
            <p class="muted"><?= e(t('status_pages.intro')) ?></p>
        </div>
        <a class="button" href="<?= e(url('/status-pages/new')) ?>"><?= e(t('status_pages.create')) ?></a>
    </header>
    <?php if ($notice !== null): ?>
    <?= $view->partial('alert', ['kind' => 'up', 'text' => t("status_pages.notice.$notice")]) ?>
    <?php endif; ?>

    <section class="box" aria-labelledby="pages-title">
        <h2 class="visually-hidden" id="pages-title"><?= e($title) ?></h2>
        <?php if ($pages === []): ?>
        <p class="box__body"><?= e(t('status_pages.empty')) ?></p>
        <?php endif; ?>
        <?php foreach ($pages as $page): ?>
        <div class="entry">
            <div class="entry__text">
                <a href="<?= e(url("/status-pages/{$page['id']}")) ?>"><b><?= e($page['title']) ?></b></a>
                <span class="small muted">/status/<?= e($page['slug']) ?> · <?= e(t($page['monitor_count'] === 1 ? 'status_pages.monitors_one' : 'status_pages.monitors_other', ['count' => $page['monitor_count']])) ?></span>
            </div>
            <?php if ($page['password_hash'] !== null): ?>
            <span class="small muted"><?= e(t('status_pages.protected')) ?></span>
            <?php endif; ?>
            <a class="button is-secondary" href="<?= e(url("/status/{$page['slug']}")) ?>"><?= e(t('status_pages.open')) ?><span class="visually-hidden">: <?= e($page['title']) ?></span></a>
        </div>
        <?php endforeach; ?>
    </section>
</div>
</div>
