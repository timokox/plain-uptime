<?php

declare(strict_types=1);

$title = t('mail.title');
$firstError = array_key_first($errors);
$field = static fn (string $name, array $options = []): string => $view->partial('field', $options + [
    'name' => $name,
    'type' => 'text',
    'label' => t("mail.field.$name"),
    'value' => $input[$name] ?? '',
    'hint' => null,
    'error' => isset($errors[$name]) ? t($errors[$name]) : null,
    'autocomplete' => 'off',
    'isFocused' => $firstError === $name,
]);
$encryptionTexts = array_map(static fn (string $name): string => t("mail.encryption.$name"), $encryptions);
?>
<div class="page">
    <header class="page__intro">
        <p><a href="<?= e(url('/channels')) ?>"><?= e(t('channels.back')) ?></a></p>
        <h1><?= e($title) ?></h1>
        <p class="page__hint"><?= e(t('mail.intro')) ?></p>
        <?php if ($errors !== []): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('channels.invalid')) ?></span></p>
        <?php endif; ?>
        <?php if ($isUnreadable): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('notify.error.settings_unreadable')) ?></span></p>
        <?php endif; ?>
    </header>

    <form class="form" method="post" action="<?= e(url('/mail')) ?>" novalidate>
        <?= $view->partial('csrf') ?>
        <?= $field('base_url', ['type' => 'url', 'hint' => t('mail.field.base_url_hint')]) ?>
        <?= $field('from', ['type' => 'email', 'hint' => t('mail.field.from_hint')]) ?>

        <fieldset class="fieldset" aria-describedby="smtp-hint">
            <legend class="fieldset__title"><?= e(t('mail.smtp')) ?></legend>
            <p class="field__hint" id="smtp-hint"><?= e(t('mail.smtp_hint')) ?></p>
            <?= $field('host', ['isRequired' => false]) ?>
            <?= $field('port', ['type' => 'number', 'isRequired' => false, 'min' => 1, 'max' => 65535]) ?>
            <?= $view->partial('select', [
                'name' => 'encryption',
                'label' => t('mail.field.encryption'),
                'value' => $input['encryption'],
                'options' => array_combine($encryptions, $encryptionTexts),
                'error' => isset($errors['encryption']) ? t($errors['encryption']) : null,
                'isFocused' => $firstError === 'encryption',
            ]) ?>
            <?= $field('username', ['isRequired' => false]) ?>
            <?= $field('password', [
                'type' => 'password',
                'isRequired' => false,
                'autocomplete' => 'new-password',
                'hint' => $hasPassword ? t('channels.stored') : null,
            ]) ?>
        </fieldset>

        <div class="actions">
            <button class="button" type="submit"><?= e(t('monitors.save')) ?></button>
            <a class="button is-secondary" href="<?= e(url('/channels')) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>
</div>
