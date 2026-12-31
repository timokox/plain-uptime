<?php

declare(strict_types=1);

$title = t('install.done.title');
?>
<div class="gate is-wide">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t('install.done.text', ['name' => $name])) ?></p>
        <p><a class="button" href="<?= e(url('/')) ?>"><?= e(t('install.done.continue')) ?></a></p>
    </header>

    <section class="box" aria-labelledby="cron-title">
        <div class="box__head"><h2 id="cron-title"><?= e(t('install.done.cron_title')) ?></h2></div>
        <div class="box__body">
        <p><?= e(t('install.done.cron_intro')) ?></p>

        <?= $view->partial('cron-setup', ['cronCommand' => $cronCommand, 'cronUrl' => $cronUrl]) ?>
        </div>
    </section>
</div>
