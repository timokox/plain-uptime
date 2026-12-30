<?php

declare(strict_types=1);

$title = t('login.title');
?>
<div class="page">
    <h1><?= e($title) ?></h1>
    <form class="form" method="post" action="<?= e(url('/login')) ?>">
        <?php if ($alert !== null): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e($alert) ?></span></p>
        <?php endif; ?>
        <?php if ($challenge !== null): ?>
        <div class="captcha" data-module="captcha" hidden>
            <p><?= e(t('login.captcha')) ?></p>
            <altcha-widget auto="onload" language="<?= e($locale) ?>" challenge="<?= e($challenge) ?>" configuration="<?= e('{"humanInteractionSignature":false}') ?>"></altcha-widget>
        </div>
        <?php endif; ?>
        <?= $view->partial('csrf', ['token' => $token]) ?>
        <?= $view->partial('field', [
            'name' => 'username',
            'type' => 'text',
            'label' => t('login.username'),
            'value' => $username,
            'hint' => null,
            'error' => null,
            'autocomplete' => 'username',
            'isFocused' => $username === '',
        ]) ?>
        <?= $view->partial('field', [
            'name' => 'password',
            'type' => 'password',
            'label' => t('login.password'),
            'value' => '',
            'hint' => null,
            'error' => null,
            'autocomplete' => 'current-password',
            'isFocused' => $username !== '',
        ]) ?>
        <button class="button" type="submit"><?= e(t('login.submit')) ?></button>
    </form>
    <p><a href="<?= e(url('/recover')) ?>"><?= e(t('login.forgotten')) ?></a></p>
</div>
