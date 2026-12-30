<?php

declare(strict_types=1);

// Expects $errors (field => translation key). For somebody who sets a password without knowing the old one.
?>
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
