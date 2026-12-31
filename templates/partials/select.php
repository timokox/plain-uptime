<?php

declare(strict_types=1);

// Expects $name, $label, $value, $options (value => text), $error (text or null) and $isFocused. $hint is optional.
$describedBy = implode(' ', array_filter([
    isset($hint) ? "{$name}-hint" : null,
    $error === null ? null : "{$name}-error",
]));
?>
<div class="field">
    <label class="field__label" for="<?= e($name) ?>"><?= e($label) ?></label>
    <?php if (isset($hint)): ?>
    <p class="field__hint" id="<?= e($name) ?>-hint"><?= e($hint) ?></p>
    <?php endif; ?>
    <select class="field__input" id="<?= e($name) ?>" name="<?= e($name) ?>"
        <?php if ($describedBy !== ''): ?>aria-describedby="<?= e($describedBy) ?>"<?php endif; ?>
        <?php if ($error !== null): ?>aria-invalid="true"<?php endif; ?>
        <?php if ($isFocused): ?>autofocus<?php endif; ?>>
        <?php foreach ($options as $option => $text): ?>
        <option value="<?= e($option) ?>"<?php if ((string) $option === $value): ?> selected<?php endif; ?>><?= e($text) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if ($error !== null): ?>
    <p class="field__error" id="<?= e($name) ?>-error"><?= $view->partial('icons/error') ?><span><?= e($error) ?></span></p>
    <?php endif; ?>
</div>
