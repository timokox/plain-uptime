<?php

declare(strict_types=1);

use App\Checks\MonitorForm;
use App\Checks\TlsType;

$isNew = $monitor === null;
$title = t($isNew ? 'monitors.new_title' : 'monitors.edit_title');
$address = $isNew ? '/monitors' : "/monitors/{$monitor['id']}";
$error = static fn (string $field): ?string => isset($errors[$field]) ? t($errors[$field]) : null;
$firstError = array_key_first($errors);
$isHttp = in_array($type, ['http', 'keyword'], true);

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
$isFirstFocused = static fn (string $name): bool => $firstError === $name || ($isNew && $firstError === null);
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
$keywordTexts = array_map(static fn (string $mode): string => t("monitors.keyword_mode.$mode"), $keywordModes);
$recordTexts = array_map(static fn (string $name): string => t("monitors.record_type.$name"), $recordTypes);
// An error must not hide behind the closed part.
$advanced = ['method', 'expected_statuses', 'timeout', 'confirm_failures', 'username', 'password'];
$isAdvancedOpen = array_filter(
    array_keys($errors),
    static fn (string $name): bool => in_array($name, $advanced, true) || str_starts_with($name, 'header_'),
) !== [];
$graceTexts = array_map(static fn (int $seconds): string => t("monitors.interval.$seconds"), $graces);
$intervalTexts = array_map(static fn (int $seconds): string => t("monitors.interval.$seconds"), $intervals);
?>
<div class="stack is-form">
    <header class="head">
        <div class="head__text">
            <p class="small"><a href="<?= e(url($isNew ? '/' : $address)) ?>"><?= e($isNew ? t('monitors.back') : $monitor['name']) ?></a></p>
            <h1><?= e($title) ?></h1>
            <?php if ($isNew): ?>
            <p class="muted"><?= e(t($isPassive ? 'monitors.new_heartbeat' : 'monitors.new_text')) ?></p>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($isNew): ?>
    <nav class="choice" aria-label="<?= e(t('monitors.type_label')) ?>">
        <?php foreach ($types as $name): ?>
        <a href="<?= e(url('/monitors/new', ['type' => $name])) ?>"<?php if ($name === $type): ?> aria-current="true"<?php endif; ?>><?= e(t("monitors.type.$name")) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
    <?= $view->partial('alert', ['kind' => 'error', 'text' => t('monitors.invalid')]) ?>
    <?php endif; ?>
    <?php if ($isUnreadable): ?>
    <?= $view->partial('alert', ['kind' => 'error', 'text' => t('monitors.unreadable')]) ?>
    <?php endif; ?>

    <form class="box" method="post" action="<?= e(url($address)) ?>" novalidate>
        <?= $view->partial('csrf') ?>
        <?php if ($isNew): ?>
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <?php endif; ?>
        <section class="part" aria-labelledby="what-title">
            <div class="part__why">
                <h2 id="what-title"><?= e(t('monitors.part.what')) ?></h2>
                <p class="small muted"><?= e(t("monitors.what.$type")) ?></p>
            </div>
            <div class="part__fields">
                <?php if (in_array($type, ['tcp', 'tls'], true)): ?>
                <?= $field('host', ['hint' => t('monitors.field.host_hint'), 'isFocused' => $isFirstFocused('host')]) ?>
                <?= $field('port', [
                    'type' => 'number',
                    'hint' => t($type === 'tls' ? 'monitors.field.tls_port_hint' : 'monitors.field.port_hint'),
                    'min' => 1,
                    'max' => 65535,
                ]) ?>
                <?php if ($type === 'tls'): ?>
                <?= $field('warn_days', [
                    'type' => 'number',
                    'hint' => t('monitors.field.warn_days_hint', ['max' => TlsType::MAX_WARN_DAYS]),
                    'min' => 1,
                    'max' => TlsType::MAX_WARN_DAYS,
                ]) ?>
                <?php endif; ?>
                <?php elseif ($type === 'dns'): ?>
                <?= $field('domain', ['hint' => t('monitors.field.domain_hint'), 'isFocused' => $isFirstFocused('domain')]) ?>
                <?= $select('record_type', array_combine($recordTypes, $recordTexts)) ?>
                <?= $view->partial('textarea', [
                    'name' => 'expected',
                    'label' => t('monitors.field.expected'),
                    'hint' => t('monitors.field.expected_hint'),
                    'value' => $input['expected'],
                    'rows' => 3,
                    'error' => $error('expected'),
                    'isFocused' => $firstError === 'expected',
                ]) ?>
                <?php elseif (!$isPassive): ?>
                <?= $field('url', ['type' => 'url', 'hint' => t('monitors.field.url_hint'), 'isFocused' => $isFirstFocused('url')]) ?>
                <?php endif; ?>
                <?php if ($type === 'keyword'): ?>
                <?= $field('keyword', ['hint' => t('monitors.field.keyword_hint')]) ?>
                <?= $select('keyword_mode', array_combine($keywordModes, $keywordTexts)) ?>
                <label class="checkbox">
                    <input type="checkbox" name="is_case_sensitive" value="1"<?php if ($input['is_case_sensitive']): ?> checked<?php endif; ?>>
                    <span><?= e(t('monitors.field.is_case_sensitive')) ?></span>
                </label>
                <?php endif; ?>
                <?= $field('name', [
                    'isRequired' => $isPassive,
                    'hint' => t($isPassive ? 'monitors.field.heartbeat_name_hint' : 'monitors.field.name_hint'),
                    'isFocused' => $isPassive ? $isFirstFocused('name') : $firstError === 'name',
                ]) ?>
                <?= $field('group', ['isRequired' => false, 'hint' => t('monitors.field.group_hint'), 'suggestions' => $groups]) ?>
            </div>
        </section>

        <section class="part" aria-labelledby="often-title">
            <div class="part__why">
                <h2 id="often-title"><?= e(t('monitors.part.often')) ?></h2>
                <p class="small muted"><?= e(t($isPassive ? 'monitors.part.often_heartbeat' : 'monitors.part.often_text')) ?></p>
            </div>
            <div class="part__fields">
                <?= $select('interval', array_combine($intervals, $intervalTexts)) ?>
                <?php if ($isPassive): ?>
                <?= $select('grace', array_combine($graces, $graceTexts), t('monitors.field.grace_hint')) ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="part" id="channels" aria-labelledby="who-title">
            <div class="part__why">
                <h2 id="who-title"><?= e(t('monitors.part.who')) ?></h2>
                <p class="small muted"><?= e(t($isPassive ? 'monitors.part.who_heartbeat' : 'monitors.part.who_text')) ?></p>
            </div>
            <div class="part__fields">
                <?php if ($channels === []): ?>
                <p><?= e(t('monitors.no_channels')) ?> <a href="<?= e(url('/channels')) ?>"><?= e(t('channels.create')) ?></a></p>
                <?php else: ?>
                <?= $view->partial('checkbox-list', [
                    'name' => 'channels',
                    'options' => $channels,
                    'checked' => $channelIds,
                    'label' => t('monitors.field.channels'),
                    'hint' => null,
                ]) ?>
                <?php endif; ?>
                <?= $select('reminder', array_combine($reminders, $reminderTexts)) ?>
            </div>
        </section>

        <?php if (!$isPassive): ?>
        <details class="more"<?php if ($isAdvancedOpen): ?> open<?php endif; ?>>
            <summary><?= e(t('monitors.part.more')) ?><span class="small muted"><?= e(t('monitors.part.more_text')) ?></span></summary>
            <section class="part" aria-labelledby="success-title">
                <div class="part__why">
                    <h2 id="success-title"><?= e(t('monitors.part.success')) ?></h2>
                    <p class="small muted"><?= e(t('monitors.part.success_text')) ?></p>
                </div>
                <div class="part__fields">
                    <?php if ($isHttp): ?>
                    <?= $select('method', array_combine($methods, $methodTexts), t('monitors.field.method_hint')) ?>
                    <?= $field('expected_statuses', ['hint' => t('monitors.field.expected_statuses_hint')]) ?>
                    <?php endif; ?>
                    <?php if ($hasTimeout): ?>
                    <?= $field('timeout', [
                        'type' => 'number',
                        'hint' => t('monitors.field.timeout_hint', ['max' => MonitorForm::MAX_TIMEOUT]),
                        'min' => 1,
                        'max' => MonitorForm::MAX_TIMEOUT,
                    ]) ?>
                    <?php endif; ?>
                    <?= $field('confirm_failures', [
                        'type' => 'number',
                        'hint' => t('monitors.field.confirm_failures_hint', ['max' => MonitorForm::MAX_CONFIRMATIONS]),
                        'min' => 1,
                        'max' => MonitorForm::MAX_CONFIRMATIONS,
                    ]) ?>
                    <?php if ($isHttp): ?>
                    <label class="checkbox">
                        <input type="checkbox" name="is_following_redirects" value="1"<?php if ($input['is_following_redirects']): ?> checked<?php endif; ?>>
                        <span><?= e(t('monitors.field.redirects')) ?></span>
                    </label>
                    <?php endif; ?>
                </div>
            </section>
            <?php if ($isHttp): ?>
            <fieldset class="part" aria-describedby="login-hint">
                <legend class="visually-hidden"><?= e(t('monitors.field.login')) ?></legend>
                <div class="part__why">
                    <h2><?= e(t('monitors.field.login')) ?></h2>
                    <p class="small muted" id="login-hint"><?= e(t($hasLogin ? 'monitors.field.login_keep' : 'monitors.field.login_hint')) ?></p>
                </div>
                <div class="part__fields">
                    <?= $field('username', ['isRequired' => false]) ?>
                    <?= $field('password', ['type' => 'password', 'isRequired' => false, 'autocomplete' => 'new-password']) ?>
                    <?php if ($hasLogin): ?>
                    <label class="checkbox">
                        <input type="checkbox" name="is_login_removed" value="1">
                        <span><?= e(t('monitors.field.login_remove')) ?></span>
                    </label>
                    <?php endif; ?>
                </div>
            </fieldset>
            <fieldset class="part" aria-describedby="headers-hint">
                <legend class="visually-hidden"><?= e(t('monitors.field.headers')) ?></legend>
                <div class="part__why">
                    <h2><?= e(t('monitors.field.headers')) ?></h2>
                    <p class="small muted" id="headers-hint"><?= e(t('monitors.field.headers_hint')) ?><?php if ($storedHeaders !== []): ?> <?= e(t('monitors.field.headers_keep')) ?><?php endif; ?></p>
                </div>
                <div class="part__fields">
                    <?php foreach ($input['header_names'] as $row => $headerName): ?>
                    <?= $view->partial('header-row', [
                        'row' => $row,
                        'headerName' => $headerName,
                        'isStored' => in_array(strtolower($headerName), $storedHeaders, true),
                        'error' => $error("header_$row"),
                        'isFocused' => $firstError === "header_$row",
                    ]) ?>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <?php endif; ?>
        </details>
        <?php endif; ?>

        <div class="box__foot actions">
            <button class="button" type="submit"><?= e(t($isNew ? 'monitors.create' : 'monitors.save')) ?></button>
            <a class="button is-quiet" href="<?= e(url($isNew ? '/' : $address)) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>

    <?php if (!$isNew): ?>
    <section class="box entry" aria-labelledby="delete-title">
        <div class="entry__text">
            <h2 id="delete-title"><?= e(t('monitors.delete_section')) ?></h2>
            <p class="small muted"><?= e(t('monitors.delete_text')) ?></p>
        </div>
        <a class="button is-danger" href="<?= e(url("$address/delete")) ?>"><?= e(t('monitors.delete')) ?></a>
    </section>
    <?php endif; ?>
</div>
