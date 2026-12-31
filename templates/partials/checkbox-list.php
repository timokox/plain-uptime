<?php

declare(strict_types=1);

// Expects $name, $options (ID => text), $checked (list of IDs), $label and $hint (text or null).
// $error (text or null) is optional.
$error ??= null;
$describedBy = implode(' ', array_filter([
    $hint === null ? null : "{$name}-hint",
    $error === null ? null : "{$name}-error",
]));
?>
<fieldset class="fieldset"<?php if ($describedBy !== ''): ?> aria-describedby="<?= e($describedBy) ?>"<?php endif; ?>>
    <legend class="fieldset__title"><?= e($label) ?></legend>
    <?php if ($hint !== null): ?>
    <p class="field__hint" id="<?= e($name) ?>-hint"><?= e($hint) ?></p>
    <?php endif; ?>
    <?php if ($error !== null): ?>
    <p class="field__error" id="<?= e($name) ?>-error"><?= $view->partial('icons/error') ?><span><?= e($error) ?></span></p>
    <?php endif; ?>
    <div class="checkbox-list">
        <?php foreach ($options as $id => $text): ?>
        <label class="checkbox">
            <input type="checkbox" name="<?= e($name) ?>[]" value="<?= e($id) ?>"<?php if (in_array($id, $checked, true)): ?> checked<?php endif; ?>>
            <span><?= e($text) ?></span>
        </label>
        <?php endforeach; ?>
    </div>
</fieldset>
