<?php

declare(strict_types=1);

$isNew = $channel === null;
$title = $isNew ? t("channels.new.$type") : $channel['name'];
$address = $isNew ? '/channels' : "/channels/{$channel['id']}";
$error = static fn (string $field): ?string => isset($errors[$field]) ? t($errors[$field]) : null;
$firstError = array_key_first($errors);
$languageTexts = array_map(static fn (string $language): string => t("install.language.$language"), $languages);
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <p><a href="<?= e(url('/channels')) ?>"><?= e(t('channels.back')) ?></a></p>
        <h1><?= e($title) ?></h1>
        <?php if (!$isNew): ?>
        <p class="muted"><?= e(t("channels.type.$type")) ?><?php if ($destination !== null): ?>: <?= e($destination) ?><?php endif; ?></p>
        <?php endif; ?>
        <?php if ($notice !== null): ?>
        <?= $view->partial('alert', ['kind' => 'up', 'text' => t("channels.notice.$notice")]) ?>
        <?php endif; ?>
        <?php if ($errors !== []): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('channels.invalid')]) ?>
        <?php endif; ?>
        <?php if ($isUnreadable): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('notify.error.settings_unreadable')]) ?>
        <?php endif; ?>
        <?php if ($isMailMissing): ?>
        <p class="alert is-warning"><?= $view->partial('icons/warning') ?><span><?= e(t('channels.mail_missing')) ?> <a href="<?= e(url('/mail')) ?>"><?= e(t('mail.title')) ?></a></span></p>
        <?php endif; ?>
    </header>

    <?php if (!$isNew): ?>
    <section class="box" aria-labelledby="test-title">
        <div class="box__head"><h2 id="test-title"><?= e(t('channels.test.title')) ?></h2></div>
        <div class="box__body">
            <?php if ($test !== null && $test['error'] === null): ?>
            <?= $view->partial('alert', ['kind' => 'up', 'text' => t('channels.test.ok')]) ?>
            <?php elseif ($test !== null): ?>
            <?= $view->partial('alert', ['kind' => 'error', 'text' => t("notify.error.{$test['error']}")]) ?>
            <?php if ($test['detail'] !== null): ?>
            <?= $view->partial('facts', ['facts' => [t('check.detail') => $test['detail']]]) ?>
            <?php endif; ?>
            <?php elseif ($channel['error'] !== null): ?>
            <?= $view->partial('facts', ['facts' => array_filter([
                t('channels.last_error') => t("notify.error.{$channel['error']}"),
                t('check.detail') => $channel['error_detail'],
            ])]) ?>
            <?php endif; ?>
            <div class="actions">
                <form method="post" action="<?= e(url("$address/test")) ?>">
                    <?= $view->partial('csrf') ?>
                    <button class="button" type="submit"><?= e(t('channels.test.send')) ?></button>
                </form>
                <a class="button is-secondary" href="<?= e(url("$address/templates")) ?>"><?= e(t('templates.title')) ?></a>
                </div>
            <p class="muted"><?= e(t('channels.test.hint')) ?></p>
        </div>
    </section>
    <?php endif; ?>

    <form class="box box__body form" method="post" action="<?= e(url($address)) ?>" novalidate>
        <?= $view->partial('csrf') ?>
        <?php if ($isNew): ?>
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <?php endif; ?>
        <?= $view->partial('field', [
            'name' => 'name',
            'type' => 'text',
            'label' => t('monitors.field.name'),
            'value' => $input['name'],
            'hint' => null,
            'error' => $error('name'),
            'autocomplete' => 'off',
            'isFocused' => $firstError === 'name',
        ]) ?>
        <?php foreach ($fields as $field): ?>
        <?php $isStored = $field->isSecret && in_array($field->name, $storedFields, true); ?>
        <?= $view->partial('field', [
            'name' => $field->name,
            'type' => $field->type,
            'label' => t("channels.field.{$field->name}"),
            'value' => $input[$field->name] ?? '',
            'hint' => $isStored ? t('channels.stored') : t("channels.field.{$field->name}_hint"),
            'error' => $error($field->name),
            'autocomplete' => $field->type === 'password' ? 'new-password' : 'off',
            'isFocused' => $firstError === $field->name,
            'isRequired' => $field->isRequired && !$isStored,
        ]) ?>
        <?php if ($isStored && !$field->isRequired): ?>
        <label class="checkbox">
            <input type="checkbox" name="is_<?= e($field->name) ?>_removed" value="1">
            <span><?= e(t('channels.remove', ['field' => t("channels.field.{$field->name}")])) ?></span>
        </label>
        <?php endif; ?>
        <?php endforeach; ?>
        <?= $view->partial('select', [
            'name' => 'locale',
            'label' => t('channels.field.locale'),
            'value' => $input['locale'],
            'options' => array_combine($languages, $languageTexts),
            'error' => $error('locale'),
            'isFocused' => $firstError === 'locale',
        ]) ?>
        <?= $view->partial('select', [
            'name' => 'timezone',
            'label' => t('profile.timezone'),
            'value' => $input['timezone'],
            'options' => array_combine($timezones, $timezones),
            'error' => $error('timezone'),
            'isFocused' => $firstError === 'timezone',
        ]) ?>
        <label class="checkbox">
            <input type="checkbox" name="is_enabled" value="1"<?php if ($input['is_enabled']): ?> checked<?php endif; ?>>
            <span><?= e(t('channels.field.is_enabled')) ?></span>
        </label>
        <label class="checkbox">
            <input type="checkbox" name="is_default" value="1"<?php if ($input['is_default']): ?> checked<?php endif; ?>>
            <span><?= e(t('channels.field.is_default')) ?></span>
        </label>
        <?php if ($monitors !== []): ?>
        <?= $view->partial('checkbox-list', [
            'name' => 'monitors',
            'options' => $monitors,
            'checked' => $input['monitors'],
            'label' => t('monitors.title'),
            'hint' => t('channels.field.monitors_hint'),
        ]) ?>
        <?php endif; ?>
        <div class="actions">
            <button class="button" type="submit"><?= e(t($isNew ? 'channels.create' : 'monitors.save')) ?></button>
            <a class="button is-secondary" href="<?= e(url('/channels')) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>

    <?php if (!$isNew): ?>
    <section class="box entry" aria-labelledby="delete-title">
        <div class="entry__text">
            <h2 id="delete-title"><?= e(t('channels.delete_section')) ?></h2>
            <p class="small muted"><?= e(t('channels.delete_text')) ?></p>
        </div>
        <a class="button is-danger" href="<?= e(url("$address/delete")) ?>"><?= e(t('monitors.delete')) ?></a>
    </section>
    <?php endif; ?>
</div>
</div>
