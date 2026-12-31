<?php

declare(strict_types=1);

// $username is null when the link is not valid (any more).
$title = t('form.password');
?>
<div class="gate">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <?php if ($username === null): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('reset.invalid')]) ?>
        <?php else: ?>
        <p><?= e(t('reset.password_text', ['username' => $username])) ?></p>
        <?php endif; ?>
    </header>

    <?php if ($username === null): ?>
    <p><a href="<?= e(url('/reset')) ?>"><?= e(t('reset.again')) ?></a></p>
    <?php else: ?>
    <form class="box box__body form" method="post" action="<?= e(url("/reset/$resetToken")) ?>">
        <?= $view->partial('csrf', ['token' => $token]) ?>
        <?= $view->partial('new-password', ['errors' => $errors]) ?>
        <button class="button" type="submit"><?= e(t('recover.submit')) ?></button>
    </form>
    <?php endif; ?>
    <p><a href="<?= e(url('/login')) ?>"><?= e(t('recover.back')) ?></a></p>
</div>
