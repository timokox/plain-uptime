<?php

declare(strict_types=1);

$title = t('home.title');
?>
<article class="notice">
    <h1><?= e($title) ?></h1>
    <p class="notice__text"><?= e(t('home.intro', ['name' => $name])) ?></p>
    <dl class="facts">
        <div class="facts__row">
            <dt><?= e(t('home.state_label')) ?></dt>
            <dd><span class="state is-up"><?= $view->partial('icons/check') ?><?= e(t('home.state_up')) ?></span></dd>
        </div>
        <div class="facts__row">
            <dt><?= e(t('home.version_label')) ?></dt>
            <dd class="facts__code"><?= e($version) ?></dd>
        </div>
    </dl>
    <p><a class="button" href="<?= e(url('/monitors')) ?>"><?= e(t('home.to_monitors')) ?></a></p>
</article>
