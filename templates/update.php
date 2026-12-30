<?php

declare(strict_types=1);

$title = t($pending === [] ? 'update.done_title' : 'update.title');
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <?php if ($isFailed): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('update.failed')) ?></span></p>
        <?php endif; ?>
        <p><?= e(t($pending === [] ? 'update.done_text' : 'update.text')) ?></p>
    </header>

    <?php if ($pending === []): ?>
    <p><a class="button" href="<?= e(url('/')) ?>"><?= e(t('error.back_home')) ?></a></p>
    <?php else: ?>
    <section class="page__section" aria-labelledby="pending-title">
        <h2 id="pending-title"><?= e(t('update.pending_title')) ?></h2>
        <ul class="checks">
            <?php foreach ($pending as $version): ?>
            <li class="checks__item"><code><?= e($version) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <p class="alert is-warning"><?= $view->partial('icons/warning') ?><span><?= e(t('update.backup')) ?></span></p>
        <form method="post" action="<?= e(url('/update')) ?>">
            <?= $view->partial('csrf') ?>
            <button class="button" type="submit"><?= e(t('update.submit')) ?></button>
        </form>
    </section>
    <?php endif; ?>
</div>
