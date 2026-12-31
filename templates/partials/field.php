<?php

declare(strict_types=1);

// Expects $name, $type, $label, $value, $hint and $error (texts or null), $autocomplete and $isFocused.
// $isRequired is optional, as are $min and $max for numbers and $suggestions (list of texts).
$suggestions ??= [];
$describedBy = implode(' ', array_filter([
    $hint === null ? null : "{$name}-hint",
    $error === null ? null : "{$name}-error",
]));
?>
<div class="field">
    <label class="field__label" for="<?= e($name) ?>"><?= e($label) ?></label>
    <?php if ($hint !== null): ?>
    <p class="field__hint" id="<?= e($name) ?>-hint"><?= e($hint) ?></p>
    <?php endif; ?>
    <input class="field__input" id="<?= e($name) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>"
        value="<?= e($value) ?>" autocomplete="<?= e($autocomplete) ?>" autocapitalize="none" spellcheck="false"
        <?php if ($isRequired ?? true): ?>required<?php endif; ?>
        <?php if (isset($min, $max)): ?>min="<?= e($min) ?>" max="<?= e($max) ?>"<?php endif; ?>
        <?php if ($suggestions !== []): ?>list="<?= e($name) ?>-list"<?php endif; ?>
        <?php if ($describedBy !== ''): ?>aria-describedby="<?= e($describedBy) ?>"<?php endif; ?>
        <?php if ($error !== null): ?>aria-invalid="true"<?php endif; ?>
        <?php if ($isFocused): ?>autofocus<?php endif; ?>>
    <?php if ($suggestions !== []): ?>
    <datalist id="<?= e($name) ?>-list">
        <?php foreach ($suggestions as $suggestion): ?>
        <option value="<?= e($suggestion) ?>"></option>
        <?php endforeach; ?>
    </datalist>
    <?php endif; ?>
    <?php if ($error !== null): ?>
    <p class="field__error" id="<?= e($name) ?>-error"><?= $view->partial('icons/error') ?><span><?= e($error) ?></span></p>
    <?php endif; ?>
</div>
