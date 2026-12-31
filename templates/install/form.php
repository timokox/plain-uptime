<?php

declare(strict_types=1);

$title = t('install.title');
$icons = ['ok' => 'check', 'warning' => 'warning', 'error' => 'error'];
$states = ['ok' => 'is-up', 'warning' => 'is-warning', 'error' => 'is-down'];
$alert = match (true) {
    $isBlocked => 'install.blocked',
    $isFailed => 'install.failed',
    $errors !== [] => 'install.invalid',
    default => null,
};
$fields = [
    ['name' => 'username', 'type' => 'text', 'autocomplete' => 'username', 'hint' => t('install.field.username_hint')],
    ['name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'hint' => null],
    ['name' => 'password', 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => t('install.field.password_hint')],
    ['name' => 'password_repeat', 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => null],
];
?>
<div class="gate is-wide">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t('install.intro', ['name' => $name])) ?></p>
        <nav class="languages" aria-label="<?= e(t('install.language_switch')) ?>">
            <?php foreach ($languages as $language): ?>
            <a href="<?= e(url('/install', ['lang' => $language])) ?>" lang="<?= e($language) ?>" hreflang="<?= e($language) ?>"<?php if ($language === $locale): ?> aria-current="true"<?php endif; ?>><?= e(t("install.language.$language")) ?></a>
            <?php endforeach; ?>
        </nav>
    </header>

    <?php if ($alert !== null): ?>
    <?= $view->partial('alert', ['kind' => 'error', 'text' => t($alert)]) ?>
    <?php endif; ?>

    <section class="box" aria-labelledby="checks-title">
        <div class="box__head"><h2 id="checks-title"><?= e(t('install.checks_title')) ?></h2></div>
        <ul class="checks">
            <?php foreach ($checks as $check): ?>
            <li class="checks__item">
                <span class="checks__label"><?= e(t("install.check.{$check->name}.label")) ?></span>
                <span class="state <?= e($states[$check->status->value]) ?>"><?= $view->partial('icons/' . $icons[$check->status->value]) ?><?= e(t("install.status.{$check->status->value}")) ?></span>
                <span class="checks__text"><?= e(t("install.check.{$check->name}.{$check->textKey}", $check->params)) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($isBlocked): ?>
        <p class="box__foot"><a class="button" href="<?= e(url('/install', ['lang' => $locale])) ?>"><?= e(t('install.check_again')) ?></a></p>
        <?php endif; ?>
    </section>

    <?php if (!$isBlocked): ?>
    <section class="box" aria-labelledby="form-title">
        <div class="box__head"><h2 id="form-title"><?= e(t('install.form_title')) ?></h2></div>
        <form class="box__body form" method="post" action="<?= e(url('/install', ['lang' => $locale])) ?>">
            <?= $view->partial('csrf', ['token' => $token]) ?>
            <?php foreach ($fields as $field): ?>
            <?= $view->partial('field', $field + [
                'label' => t("install.field.{$field['name']}"),
                'value' => $values[$field['name']] ?? '',
                'error' => isset($errors[$field['name']]) ? t($errors[$field['name']]) : null,
                'isFocused' => array_key_first($errors) === $field['name'],
            ]) ?>
            <?php endforeach; ?>
            <div class="field">
                <label class="field__label" for="language"><?= e(t('install.field.language')) ?></label>
                <select class="field__input" id="language" name="language"<?php if (isset($errors['language'])): ?> aria-invalid="true" aria-describedby="language-error"<?php endif; ?>>
                    <?php foreach ($languages as $language): ?>
                    <option value="<?= e($language) ?>"<?php if ($language === $locale): ?> selected<?php endif; ?>><?= e(t("install.language.$language")) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['language'])): ?>
                <p class="field__error" id="language-error"><?= $view->partial('icons/error') ?><span><?= e(t($errors['language'])) ?></span></p>
                <?php endif; ?>
            </div>
            <button class="button" type="submit"><?= e(t('install.submit')) ?></button>
        </form>
    </section>
    <?php endif; ?>
</div>
