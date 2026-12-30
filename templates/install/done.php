<?php

declare(strict_types=1);

$title = t('install.done.title');
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t('install.done.text', ['name' => $name])) ?></p>
        <p><a class="button" href="<?= e(url('/')) ?>"><?= e(t('install.done.continue')) ?></a></p>
    </header>

    <section class="page__section" aria-labelledby="cron-title">
        <h2 id="cron-title"><?= e(t('install.done.cron_title')) ?></h2>
        <p><?= e(t('install.done.cron_intro')) ?></p>

        <?= $view->partial('cron-setup', ['cronCommand' => $cronCommand, 'cronUrl' => $cronUrl]) ?>
    </section>
</div>
