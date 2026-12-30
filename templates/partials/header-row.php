<?php

declare(strict_types=1);

// Expects $row, $headerName, $isStored, $error (text or null) and $isFocused.
$invalid = $error === null ? '' : " aria-invalid=\"true\" aria-describedby=\"header_{$row}-error\"";
$number = ['number' => $row + 1];
?>
<div class="header-row">
    <label class="visually-hidden" for="header-name-<?= e($row) ?>"><?= e(t('monitors.field.header_name', $number)) ?></label>
    <input class="field__input" id="header-name-<?= e($row) ?>" name="header_names[<?= e($row) ?>]" type="text" value="<?= e($headerName) ?>"
        placeholder="<?= e(t('monitors.field.header_name_short')) ?>"
        autocomplete="off" autocapitalize="none" spellcheck="false"<?= $invalid ?><?php if ($isFocused): ?> autofocus<?php endif; ?>>
    <label class="visually-hidden" for="header-value-<?= e($row) ?>"><?= e(t('monitors.field.header_value', $number)) ?></label>
    <input class="field__input" id="header-value-<?= e($row) ?>" name="header_values[<?= e($row) ?>]" type="text" value=""
        placeholder="<?= e(t($isStored ? 'monitors.field.header_stored' : 'monitors.field.header_value_short')) ?>"
        autocomplete="off" autocapitalize="none" spellcheck="false"<?= $invalid ?>>
    <?php if ($error !== null): ?>
    <p class="field__error" id="header_<?= e($row) ?>-error"><?= $view->partial('icons/error') ?><span><?= e($error) ?></span></p>
    <?php endif; ?>
</div>
