<?php

declare(strict_types=1);

$title = t('monitors.delete_title', ['name' => $page['title']]);
?>
<div class="gate is-wide">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t('status_pages.delete_text')) ?></p>
    </header>
    <form class="actions" method="post" action="<?= e(url("/status-pages/{$page['id']}/delete")) ?>">
        <?= $view->partial('csrf') ?>
        <button class="button is-danger" type="submit"><?= e(t('monitors.delete_submit')) ?></button>
        <a class="button is-secondary" href="<?= e(url("/status-pages/{$page['id']}")) ?>"><?= e(t('monitors.cancel')) ?></a>
    </form>
</div>
