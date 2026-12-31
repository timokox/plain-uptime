<?php

declare(strict_types=1);

$title = t('recover.title');
?>
<div class="gate is-wide">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t($isProven ? 'recover.proven' : 'recover.text', ['username' => $username])) ?></p>
        <?php if ($isMissing && !$isProven): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('recover.missing')]) ?>
        <?php endif; ?>
    </header>

    <form class="box box__body form" method="post" action="<?= e(url('/recover')) ?>">
        <?= $view->partial('csrf', ['token' => $token]) ?>
        <?php if ($isProven): ?>
        <?= $view->partial('new-password', ['errors' => $errors]) ?>
        <button class="button" type="submit"><?= e(t('recover.submit')) ?></button>
        <?php else: ?>
        <ol class="steps">
            <li><?= e(t('recover.step_file')) ?>
                <pre class="code"><code><?= e($fileName) ?></code></pre>
                <a href="data:text/plain,reset" download="<?= e($fileName) ?>"><?= e(t('recover.download')) ?></a></li>
            <li><?= e(t('recover.step_upload')) ?></li>
            <li><?= e(t('recover.step_continue')) ?></li>
        </ol>
        <button class="button" type="submit"><?= e(t('recover.continue')) ?></button>
        <?php endif; ?>
    </form>
    <p><a href="<?= e(url('/login')) ?>"><?= e(t('recover.back')) ?></a></p>
</div>
