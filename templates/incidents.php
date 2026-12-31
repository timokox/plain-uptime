<?php

declare(strict_types=1);

$title = t('incidents.title');
?>
<div class="stack">
    <header class="head">
        <div class="head__text">
            <h1 id="incidents-title"><?= e($title) ?></h1>
            <p class="muted"><?= e(t('incidents.intro')) ?></p>
        </div>
    </header>

    <?php if ($incidents === []): ?>
    <div class="box empty">
        <p><?= e(t('incidents.empty')) ?></p>
    </div>
    <?php else: ?>
    <div class="box">
        <?= $view->partial('incident-table', ['incidents' => $incidents, 'hasMonitor' => true, 'labelledBy' => 'incidents-title']) ?>
    </div>
    <?php endif; ?>

    <?php if ($page > 1 || $hasOlder): ?>
    <nav class="actions" aria-label="<?= e(t('incidents.pages')) ?>">
        <?php if ($page > 1): ?>
        <a class="button is-secondary" rel="prev" href="<?= e(url('/incidents', $page === 2 ? [] : ['page' => $page - 1])) ?>"><?= e(t('incidents.newer')) ?></a>
        <?php endif; ?>
        <span><?= e(t('incidents.page', ['page' => $page])) ?></span>
        <?php if ($hasOlder): ?>
        <a class="button is-secondary" rel="next" href="<?= e(url('/incidents', ['page' => $page + 1])) ?>"><?= e(t('incidents.older')) ?></a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>
</div>
