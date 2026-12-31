<?php

declare(strict_types=1);

$title = t('recover.title');
?>
<div class="gate">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <?php if ($isSent): ?>
        <?= $view->partial('alert', ['kind' => 'up', 'text' => t('reset.sent')]) ?>
        <p><?= e(t('reset.sent_hint')) ?></p>
        <?php else: ?>
        <p><?= e(t('reset.text')) ?></p>
        <?php endif; ?>
        <?php if ($minutesLocked !== null): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('reset.locked', ['minutes' => $minutesLocked])]) ?>
        <?php endif; ?>
    </header>

    <?php if (!$isSent): ?>
    <form class="box box__body form" method="post" action="<?= e(url('/reset')) ?>">
        <?= $view->partial('csrf', ['token' => $token]) ?>
        <?= $view->partial('field', [
            'name' => 'email',
            'type' => 'email',
            'label' => t('install.field.email'),
            'value' => $email,
            'hint' => null,
            'error' => $error === null ? null : t($error),
            'autocomplete' => 'email',
            'isFocused' => true,
        ]) ?>
        <button class="button" type="submit"><?= e(t('reset.submit')) ?></button>
    </form>
    <?php endif; ?>
    <p><a href="<?= e(url('/recover')) ?>"><?= e(t('reset.without_mail')) ?></a></p>
    <p><a href="<?= e(url('/login')) ?>"><?= e(t('recover.back')) ?></a></p>
</div>
