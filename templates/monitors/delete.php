<?php

declare(strict_types=1);

$title = t('monitors.delete_title', ['name' => $monitor['name']]);
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <p class="page__hint"><?= e($monitor['target']) ?></p>
        <p><?= e(t('monitors.delete_text')) ?></p>
    </header>
    <form class="actions" method="post" action="<?= e(url("/monitors/{$monitor['id']}/delete")) ?>">
        <?= $view->partial('csrf') ?>
        <button class="button is-danger" type="submit"><?= e(t('monitors.delete_submit')) ?></button>
        <a class="button is-secondary" href="<?= e(url("/monitors/{$monitor['id']}")) ?>"><?= e(t('monitors.cancel')) ?></a>
    </form>
</div>
