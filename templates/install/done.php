<?php

declare(strict_types=1);

$title = t('install.done.title');
?>
<div class="setup">
    <header class="setup__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t('install.done.text', ['name' => $name])) ?></p>
        <p><a class="button" href="<?= e(url('/')) ?>"><?= e(t('install.done.continue')) ?></a></p>
    </header>

    <section class="setup__section" aria-labelledby="cron-title">
        <h2 id="cron-title"><?= e(t('install.done.cron_title')) ?></h2>
        <p class="alert is-warning"><?= $view->partial('icons/warning') ?><span><?= e(t('install.done.cron_not_yet')) ?></span></p>
        <p><?= e(t('install.done.cron_intro')) ?></p>

        <h3><?= e(t('install.done.cron_command')) ?></h3>
        <pre class="code"><code><?= e($cronCommand) ?></code></pre>
        <p class="setup__hint"><?= e(t('install.done.cron_command_hint')) ?></p>

        <h3><?= e(t('install.done.cron_url')) ?></h3>
        <pre class="code"><code><?= e($cronUrl) ?></code></pre>
        <p class="setup__hint"><?= e(t('install.done.cron_url_hint')) ?></p>
    </section>
</div>
