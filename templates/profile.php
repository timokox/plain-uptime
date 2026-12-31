<?php

declare(strict_types=1);

$title = t('profile.title');
$error = static fn (string $field): ?string => isset($errors[$field]) ? t($errors[$field]) : null;
$accountFields = [
    ['name' => 'username', 'type' => 'text', 'autocomplete' => 'username', 'hint' => t('profile.username_hint'), 'value' => $account['username']],
    ['name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'hint' => t('profile.email_hint'), 'value' => $account['email']],
    ['name' => 'account_password', 'type' => 'password', 'autocomplete' => 'current-password', 'hint' => null, 'value' => ''],
];
$passwordFields = [
    ['name' => 'current_password', 'autocomplete' => 'current-password', 'hint' => null],
    ['name' => 'password', 'autocomplete' => 'new-password', 'hint' => t('form.password_hint')],
    ['name' => 'password_repeat', 'autocomplete' => 'new-password', 'hint' => null],
];
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <?php if ($saved !== null): ?>
        <p class="alert is-up" role="status"><?= $view->partial('icons/check') ?><span><?= e(t("profile.saved.$saved")) ?></span></p>
        <?php endif; ?>
        <dl class="facts">
            <div class="facts__row">
                <dt><?= e(t('profile.local_time')) ?></dt>
                <dd><?= e(formatTime($now)) ?></dd>
            </div>
        </dl>
    </header>

    <section class="page__section" aria-labelledby="account-title">
        <h2 id="account-title"><?= e(t('profile.account_title')) ?></h2>
        <form class="form" method="post" action="<?= e(url('/profile/account')) ?>" novalidate>
            <?= $view->partial('csrf') ?>
            <?php foreach ($accountFields as $field): ?>
            <?= $view->partial('field', $field + [
                'label' => t("profile.field.{$field['name']}"),
                'error' => $error($field['name']),
                'isFocused' => array_key_first($errors) === $field['name'],
            ]) ?>
            <?php endforeach; ?>
            <button class="button" type="submit"><?= e(t('profile.save')) ?></button>
        </form>
    </section>

    <section class="page__section" aria-labelledby="settings-title">
        <h2 id="settings-title"><?= e(t('profile.settings_title')) ?></h2>
        <form class="form" method="post" action="<?= e(url('/profile')) ?>">
            <?= $view->partial('csrf') ?>
            <div class="field">
                <label class="field__label" for="language"><?= e(t('profile.language')) ?></label>
                <select class="field__input" id="language" name="language"<?php if ($error('language') !== null): ?> aria-invalid="true" aria-describedby="language-error"<?php endif; ?>>
                    <?php foreach ($languages as $language): ?>
                    <option value="<?= e($language) ?>"<?php if ($language === $currentUser['locale']): ?> selected<?php endif; ?>><?= e(t("install.language.$language")) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($error('language') !== null): ?>
                <p class="field__error" id="language-error"><?= $view->partial('icons/error') ?><span><?= e($error('language')) ?></span></p>
                <?php endif; ?>
            </div>
            <div class="field">
                <label class="field__label" for="timezone"><?= e(t('profile.timezone')) ?></label>
                <select class="field__input" id="timezone" name="timezone"<?php if ($error('timezone') !== null): ?> aria-invalid="true" aria-describedby="timezone-error"<?php endif; ?>>
                    <?php foreach ($timezones as $region => $identifiers): ?>
                    <optgroup label="<?= e($region) ?>">
                        <?php foreach ($identifiers as $identifier): ?>
                        <option value="<?= e($identifier) ?>"<?php if ($identifier === $currentUser['timezone']): ?> selected<?php endif; ?>><?= e(strtr($identifier, '_', ' ')) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endforeach; ?>
                </select>
                <?php if ($error('timezone') !== null): ?>
                <p class="field__error" id="timezone-error"><?= $view->partial('icons/error') ?><span><?= e($error('timezone')) ?></span></p>
                <?php endif; ?>
            </div>
            <button class="button" type="submit"><?= e(t('profile.save')) ?></button>
        </form>
    </section>

    <section class="page__section" aria-labelledby="password-title">
        <h2 id="password-title"><?= e(t('profile.password_title')) ?></h2>
        <p><?= e(t('profile.password_text')) ?></p>
        <form class="form" method="post" action="<?= e(url('/profile/password')) ?>">
            <?= $view->partial('csrf') ?>
            <?php foreach ($passwordFields as $field): ?>
            <?= $view->partial('field', $field + [
                'type' => 'password',
                'label' => t("form.{$field['name']}"),
                'value' => '',
                'error' => $error($field['name']),
                'isFocused' => array_key_first($errors) === $field['name'],
            ]) ?>
            <?php endforeach; ?>
            <button class="button" type="submit"><?= e(t('profile.change_password')) ?></button>
        </form>
    </section>
</div>
