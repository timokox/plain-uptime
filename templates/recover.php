<?php

declare(strict_types=1);

$title = t('recover.title');
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t($isProven ? 'recover.proven' : 'recover.text', ['username' => $username])) ?></p>
        <?php if ($isMissing && !$isProven): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('recover.missing')) ?></span></p>
        <?php endif; ?>
    </header>

    <form class="form" method="post" action="<?= e(url('/recover')) ?>">
        <?= $view->partial('csrf', ['token' => $token]) ?>
        <?php if ($isProven): ?>
        <?php foreach (['password', 'password_repeat'] as $field): ?>
        <?= $view->partial('field', [
            'name' => $field,
            'type' => 'password',
            'label' => t("form.$field"),
            'value' => '',
            'hint' => $field === 'password' ? t('form.password_hint') : null,
            'error' => isset($errors[$field]) ? t($errors[$field]) : null,
            'autocomplete' => 'new-password',
            'isFocused' => $field === (array_key_first($errors) ?? 'password'),
        ]) ?>
        <?php endforeach; ?>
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
