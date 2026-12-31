<?php

declare(strict_types=1);

$title = t($pending === [] ? 'update.done_title' : 'update.title');
?>
<div class="gate is-wide">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <?php if ($isFailed): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('update.failed')]) ?>
        <?php endif; ?>
        <p><?= e(t($pending === [] ? 'update.done_text' : 'update.text')) ?></p>
    </header>

    <?php if ($pending === []): ?>
    <p><a class="button" href="<?= e(url('/')) ?>"><?= e(t('error.back_home')) ?></a></p>
    <?php else: ?>
    <section class="box" aria-labelledby="pending-title">
        <div class="box__head"><h2 id="pending-title"><?= e(t('update.pending_title')) ?></h2></div>
        <ul class="checks">
            <?php foreach ($pending as $version): ?>
            <li class="checks__item"><code><?= e($version) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <div class="box__foot stack">
            <?= $view->partial('alert', ['kind' => 'warning', 'text' => t('update.backup')]) ?>
            <form method="post" action="<?= e(url('/update')) ?>">
                <?= $view->partial('csrf') ?>
                <button class="button" type="submit"><?= e(t('update.submit')) ?></button>
            </form>
        </div>
    </section>
    <?php endif; ?>
</div>
