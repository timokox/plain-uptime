<?php

declare(strict_types=1);

$title = t('incidents.title');
?>
<div class="page">
    <header class="page__intro">
        <h1 id="incidents-title"><?= e($title) ?></h1>
        <p class="page__hint"><?= e(t('incidents.intro')) ?></p>
    </header>

    <?php if ($incidents === []): ?>
    <p class="page__hint"><?= e(t('incidents.empty')) ?></p>
    <?php else: ?>
    <?= $view->partial('incident-table', ['incidents' => $incidents, 'hasMonitor' => true, 'labelledBy' => 'incidents-title']) ?>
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
