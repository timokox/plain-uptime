<?php

declare(strict_types=1);

$isNew = $page === null;
$title = $isNew ? t('status_pages.create') : $page['title'];
$action = $isNew ? '/status-pages' : "/status-pages/{$page['id']}";
$error = static fn (string $field): ?string => isset($errors[$field]) ? t($errors[$field]) : null;
$firstError = array_key_first($errors);
$languageTexts = array_map(static fn (string $language): string => t("install.language.$language"), $languages);
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <p><a href="<?= e(url('/status-pages')) ?>"><?= e(t('status_pages.back')) ?></a></p>
        <h1><?= e($title) ?></h1>
        <?php if ($notice !== null): ?>
        <?= $view->partial('alert', ['kind' => 'up', 'text' => t("status_pages.notice.$notice")]) ?>
        <?php endif; ?>
        <?php if ($errors !== []): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('channels.invalid')]) ?>
        <?php endif; ?>
    </header>

    <?php if (!$isNew): ?>
    <section class="box" aria-labelledby="address-title">
        <div class="box__head"><h2 id="address-title"><?= e(t('status_pages.address')) ?></h2></div>
        <div class="box__body">
            <p><a href="<?= e(url("/status/{$page['slug']}")) ?>"><?= e($address) ?></a></p>
            <?php if ($page['password_hash'] !== null): ?>
            <p class="muted"><?= e(t('status_pages.badge_protected')) ?></p>
            <?php else: ?>
            <p><?= e(t('status_pages.badge')) ?></p>
            <p><img src="<?= e(url("/status/{$page['slug']}/badge")) ?>" height="22" alt="<?= e(t('status_pages.badge_preview')) ?>"></p>
            <pre class="code"><?= e('<a href="' . e($address) . '"><img src="' . e($badgeAddress) . '" height="22" alt="Status"></a>') ?></pre>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!$isNew): ?>
    <section class="box" aria-labelledby="messages-title">
        <div class="box__head">
            <h2 id="messages-title"><?= e(t('status_messages.title')) ?></h2>
            <a class="button is-secondary" href="<?= e(url("$action/messages/new")) ?>"><?= e(t('status_messages.create')) ?></a>
        </div>
        <?php if ($messages === []): ?>
        <p class="box__body"><?= e(t('status_messages.empty')) ?></p>
        <?php endif; ?>
        <?php foreach ($messages as $message): ?>
        <div class="entry">
            <div class="entry__text">
                <a href="<?= e(url("$action/messages/{$message['id']}")) ?>"><b><?= e($message['title']) ?></b></a>
                <span class="small muted"><?= e(formatTime($message['created_at'])) ?></span>
            </div>
            <span class="state is-<?= $message['resolved_at'] === null ? 'warning' : 'up' ?>"><?= $view->partial($message['resolved_at'] === null ? 'icons/warning' : 'icons/check') ?><?= e(t("status.stage.{$message['updates'][0]['stage']}")) ?></span>
        </div>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <form class="box box__body form" method="post" action="<?= e(url($action)) ?>" enctype="multipart/form-data" novalidate>
        <?= $view->partial('csrf') ?>
        <?= $view->partial('field', [
            'name' => 'title',
            'type' => 'text',
            'label' => t('status_pages.field.title'),
            'value' => $input['title'],
            'hint' => t('status_pages.field.title_hint'),
            'error' => $error('title'),
            'autocomplete' => 'off',
            'isFocused' => $firstError === 'title',
        ]) ?>
        <?= $view->partial('field', [
            'name' => 'slug',
            'type' => 'text',
            'label' => t('status_pages.field.slug'),
            'value' => $input['slug'],
            'hint' => t('status_pages.field.slug_hint'),
            'error' => $error('slug'),
            'autocomplete' => 'off',
            'isFocused' => $firstError === 'slug',
        ]) ?>
        <?= $view->partial('select', [
            'name' => 'locale',
            'label' => t('status_pages.field.locale'),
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
            <input type="checkbox" name="is_indexed" value="1"<?php if ($input['is_indexed']): ?> checked<?php endif; ?>>
            <span><?= e(t('status_pages.field.is_indexed')) ?></span>
        </label>

        <?= $view->partial('field', [
            'name' => 'password',
            'type' => 'password',
            'label' => t('status_pages.field.password'),
            'value' => '',
            'hint' => t($isNew || $page['password_hash'] === null ? 'status_pages.field.password_hint' : 'channels.stored'),
            'error' => $error('password'),
            'autocomplete' => 'new-password',
            'isFocused' => $firstError === 'password',
            'isRequired' => false,
        ]) ?>
        <?php if (!$isNew && $page['password_hash'] !== null): ?>
        <label class="checkbox">
            <input type="checkbox" name="is_password_removed" value="1"<?php if ($input['is_password_removed'] ?? false): ?> checked<?php endif; ?>>
            <span><?= e(t('status_pages.field.password_remove')) ?></span>
        </label>
        <?php endif; ?>
        <?= $view->partial('field', [
            'name' => 'accent',
            'type' => 'text',
            'label' => t('status_pages.field.accent'),
            'value' => $input['accent'],
            'hint' => t('status_pages.field.accent_hint'),
            'error' => $error('accent'),
            'autocomplete' => 'off',
            'isFocused' => $firstError === 'accent',
            'isRequired' => false,
        ]) ?>
        <?php if ($logo !== null): ?>
        <p><img class="logo-preview" src="<?= e(url("/status/{$page['slug']}/logo", ['v' => $page['revision']])) ?>" width="<?= e($logo['width']) ?>" height="<?= e($logo['height']) ?>" alt="<?= e(t('status_pages.field.logo_current')) ?>"></p>
        <?php endif; ?>
        <?= $view->partial('field', [
            'name' => 'logo',
            'type' => 'file',
            'label' => t('status_pages.field.logo'),
            'value' => '',
            'hint' => t('status_pages.field.logo_hint'),
            'error' => $error('logo'),
            'autocomplete' => 'off',
            'isFocused' => $firstError === 'logo',
            'isRequired' => false,
        ]) ?>
        <?php if ($logo !== null): ?>
        <label class="checkbox">
            <input type="checkbox" name="is_logo_removed" value="1"<?php if ($input['is_logo_removed'] ?? false): ?> checked<?php endif; ?>>
            <span><?= e(t('status_pages.field.logo_remove')) ?></span>
        </label>
        <?php endif; ?>

        <fieldset class="fieldset" aria-describedby="monitors-hint<?php if (isset($errors['monitors'])): ?> monitors-error<?php endif; ?>">
            <legend class="fieldset__title"><?= e(t('monitors.title')) ?></legend>
            <p class="field__hint" id="monitors-hint"><?= e(t('status_pages.field.monitors_hint')) ?></p>
            <?php if (isset($errors['monitors'])): ?>
            <p class="field__error" id="monitors-error"><?= $view->partial('icons/error') ?><span><?= e($error('monitors')) ?></span></p>
            <?php endif; ?>
            <?php foreach ($monitorNames as $id => $monitorName): ?>
            <?php $row = $input['monitors'][$id] ?? ['is_shown' => false, 'name' => '', 'position' => '']; ?>
            <?php $rowError = $error("monitor_$id"); ?>
            <div class="shown-monitor">
                <label class="checkbox">
                    <input type="checkbox" name="monitors[<?= e($id) ?>][is_shown]" value="1"<?php if ($row['is_shown']): ?> checked<?php endif; ?>>
                    <span><?= e($monitorName) ?></span>
                </label>
                <label class="visually-hidden" for="monitor-<?= e($id) ?>-name"><?= e(t('status_pages.field.public_name_of', ['name' => $monitorName])) ?></label>
                <input class="field__input" id="monitor-<?= e($id) ?>-name" name="monitors[<?= e($id) ?>][name]" type="text" value="<?= e($row['name']) ?>"
                    placeholder="<?= e(t('status_pages.field.public_name')) ?>" autocomplete="off"<?php if ($rowError !== null): ?> aria-invalid="true" aria-describedby="monitor-<?= e($id) ?>-error"<?php endif; ?><?php if ($firstError === "monitor_$id"): ?> autofocus<?php endif; ?>>
                <label class="visually-hidden" for="monitor-<?= e($id) ?>-position"><?= e(t('status_pages.field.position_of', ['name' => $monitorName])) ?></label>
                <input class="field__input" id="monitor-<?= e($id) ?>-position" name="monitors[<?= e($id) ?>][position]" type="text" inputmode="numeric" value="<?= e($row['position']) ?>"
                    placeholder="<?= e(t('status_pages.field.position')) ?>" autocomplete="off">
                <?php if ($rowError !== null): ?>
                <p class="field__error" id="monitor-<?= e($id) ?>-error"><?= $view->partial('icons/error') ?><span><?= e($rowError) ?></span></p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </fieldset>

        <div class="actions">
            <button class="button" type="submit"><?= e(t($isNew ? 'status_pages.create' : 'monitors.save')) ?></button>
            <a class="button is-secondary" href="<?= e(url('/status-pages')) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>

    <?php if (!$isNew): ?>
    <section class="box entry" aria-labelledby="delete-title">
        <div class="entry__text">
            <h2 id="delete-title"><?= e(t('status_pages.delete_section')) ?></h2>
            <p class="small muted"><?= e(t('status_pages.delete_text')) ?></p>
        </div>
        <a class="button is-danger" href="<?= e(url("$action/delete")) ?>"><?= e(t('monitors.delete')) ?></a>
    </section>
    <?php endif; ?>
</div>
</div>
