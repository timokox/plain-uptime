<?php

declare(strict_types=1);

$title = t('login.code.title');
?>
<div class="gate">
    <h1><?= e($title) ?></h1>
    <form class="box box__body form" method="post" action="<?= e(url('/login/code')) ?>">
        <?php if ($alert !== null): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => $alert]) ?>
        <?php endif; ?>
        <?= $view->partial('csrf', ['token' => $token]) ?>
        <?= $view->partial('field', [
            'name' => 'code',
            'type' => 'text',
            'label' => t('login.code.label'),
            'value' => '',
            'hint' => t('login.code.hint'),
            'error' => null,
            'autocomplete' => 'one-time-code',
            'isFocused' => true,
        ]) ?>
        <button class="button" type="submit"><?= e(t('login.submit')) ?></button>
    </form>
    <div class="gate__links">
        <p><a href="<?= e(url('/recover')) ?>"><?= e(t('login.code.lost')) ?></a></p>
        <p><a href="<?= e(url('/login')) ?>"><?= e(t('recover.back')) ?></a></p>
    </div>
</div>
