<?php

declare(strict_types=1);

use App\Checks\MonitorForm;

$isNew = $monitor === null;
$title = t($isNew ? 'monitors.new_title' : 'monitors.edit_title');
$address = $isNew ? '/monitors' : "/monitors/{$monitor['id']}";
$error = static fn (string $field): ?string => isset($errors[$field]) ? t($errors[$field]) : null;
$firstError = array_key_first($errors);

$field = static fn (string $name, array $options = []): string => $view->partial('field', $options + [
    'name' => $name,
    'type' => 'text',
    'label' => t("monitors.field.$name"),
    'value' => $input[$name] ?? '',
    'hint' => null,
    'error' => $error($name),
    'autocomplete' => 'off',
    'isFocused' => $firstError === $name,
]);
$select = static fn (string $name, array $options, ?string $hint = null): string => $view->partial('select', [
    'name' => $name,
    'label' => t("monitors.field.$name"),
    'value' => $input[$name],
    'options' => $options,
    'hint' => $hint,
    'error' => $error($name),
    'isFocused' => $firstError === $name,
]);
$reminderTexts = array_map(
    static fn (int $seconds): string => t($seconds === 0 ? 'monitors.reminder_none' : "monitors.interval.$seconds"),
    $reminders,
);
$methodTexts = array_map(static fn (string $method): string => t("monitors.method.$method"), $methods);
$intervalTexts = array_map(static fn (int $seconds): string => t("monitors.interval.$seconds"), $intervals);
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <?php if ($errors !== []): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('monitors.invalid')) ?></span></p>
        <?php endif; ?>
        <?php if ($isUnreadable): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('monitors.unreadable')) ?></span></p>
        <?php endif; ?>
    </header>

    <form class="form" method="post" action="<?= e(url($address)) ?>" novalidate>
        <?= $view->partial('csrf') ?>
        <?= $field('name') ?>
        <?= $field('url', ['type' => 'url', 'hint' => t('monitors.field.url_hint')]) ?>
        <?= $select('method', array_combine($methods, $methodTexts), t('monitors.field.method_hint')) ?>
        <?= $select('interval', array_combine($intervals, $intervalTexts)) ?>
        <?= $field('timeout', [
            'type' => 'number',
            'hint' => t('monitors.field.timeout_hint', ['max' => MonitorForm::MAX_TIMEOUT]),
            'min' => 1,
            'max' => MonitorForm::MAX_TIMEOUT,
        ]) ?>
        <?= $field('confirm_failures', [
            'type' => 'number',
            'hint' => t('monitors.field.confirm_failures_hint', ['max' => MonitorForm::MAX_CONFIRMATIONS]),
            'min' => 1,
            'max' => MonitorForm::MAX_CONFIRMATIONS,
        ]) ?>
        <?= $select('reminder', array_combine($reminders, $reminderTexts)) ?>
        <?= $field('expected_statuses', ['hint' => t('monitors.field.expected_statuses_hint')]) ?>
        <label class="checkbox">
            <input type="checkbox" name="is_following_redirects" value="1"<?php if ($input['is_following_redirects']): ?> checked<?php endif; ?>>
            <span><?= e(t('monitors.field.redirects')) ?></span>
        </label>

        <fieldset class="fieldset" aria-describedby="login-hint">
            <legend class="fieldset__title"><?= e(t('monitors.field.login')) ?></legend>
            <p class="field__hint" id="login-hint"><?= e(t($hasLogin ? 'monitors.field.login_keep' : 'monitors.field.login_hint')) ?></p>
            <?= $field('username', ['isRequired' => false]) ?>
            <?= $field('password', ['type' => 'password', 'isRequired' => false, 'autocomplete' => 'new-password']) ?>
            <?php if ($hasLogin): ?>
            <label class="checkbox">
                <input type="checkbox" name="is_login_removed" value="1">
                <span><?= e(t('monitors.field.login_remove')) ?></span>
            </label>
            <?php endif; ?>
        </fieldset>

        <fieldset class="fieldset" aria-describedby="headers-hint">
            <legend class="fieldset__title"><?= e(t('monitors.field.headers')) ?></legend>
            <p class="field__hint" id="headers-hint"><?= e(t('monitors.field.headers_hint')) ?><?php if ($storedHeaders !== []): ?> <?= e(t('monitors.field.headers_keep')) ?><?php endif; ?></p>
            <?php foreach ($input['header_names'] as $row => $headerName): ?>
            <?= $view->partial('header-row', [
                'row' => $row,
                'headerName' => $headerName,
                'isStored' => in_array(strtolower($headerName), $storedHeaders, true),
                'error' => $error("header_$row"),
                'isFocused' => $firstError === "header_$row",
            ]) ?>
            <?php endforeach; ?>
        </fieldset>

        <?php if ($channels !== []): ?>
        <?= $view->partial('checkbox-list', [
            'name' => 'channels',
            'options' => $channels,
            'checked' => $channelIds,
            'label' => t('channels.title'),
            'hint' => null,
        ]) ?>
        <?php endif; ?>

        <div class="actions">
            <button class="button" type="submit"><?= e(t($isNew ? 'monitors.create' : 'monitors.save')) ?></button>
            <a class="button is-secondary" href="<?= e(url($address)) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>
</div>
