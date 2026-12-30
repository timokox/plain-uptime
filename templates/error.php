<?php

declare(strict_types=1);

$title = t("error.$status.title");
?>
<article class="notice">
    <h1><?= e($title) ?></h1>
    <p class="notice__text"><?= e(t("error.$status.text")) ?></p>
    <dl class="facts">
        <div class="facts__row">
            <dt><?= e(t('error.code_label')) ?></dt>
            <dd><span class="state is-warning"><?= $view->partial('icons/warning') ?><?= e($status) ?></span></dd>
        </div>
    </dl>
    <p><a href="<?= e(url('/')) ?>"><?= e(t('error.back_home')) ?></a></p>
</article>
