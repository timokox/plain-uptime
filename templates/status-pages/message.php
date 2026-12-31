<?php

declare(strict_types=1);

$isNew = $message === null;
$title = $isNew ? t('status_messages.create') : $message['title'];
$back = "/status-pages/{$page['id']}";
$action = $isNew ? "$back/messages" : "$back/messages/{$message['id']}";
$error = static fn (string $field): ?string => isset($errors[$field]) ? t($errors[$field]) : null;
$firstError = array_key_first($errors);
$stageTexts = array_map(static fn (string $stage): string => t("status.stage.$stage"), $stages);
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <p><a href="<?= e(url($back)) ?>"><?= e($page['title']) ?></a></p>
        <h1><?= e($title) ?></h1>
        <?php if ($notice !== null): ?>
        <?= $view->partial('alert', ['kind' => 'up', 'text' => t("status_messages.notice.$notice")]) ?>
        <?php endif; ?>
        <?php if ($errors !== []): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('channels.invalid')]) ?>
        <?php endif; ?>
    </header>

    <form class="box box__body form" method="post" action="<?= e(url($action)) ?>" novalidate>
        <?= $view->partial('csrf') ?>
        <?php if ($isNew): ?>
        <?= $view->partial('field', [
            'name' => 'title',
            'type' => 'text',
            'label' => t('status_messages.field.title'),
            'value' => $input['title'],
            'hint' => null,
            'error' => $error('title'),
            'autocomplete' => 'off',
            'isFocused' => $firstError === 'title',
        ]) ?>
        <?php else: ?>
        <h2><?= e(t('status_messages.add_update')) ?></h2>
        <?php endif; ?>
        <?= $view->partial('select', [
            'name' => 'stage',
            'label' => t('status_messages.field.stage'),
            'hint' => t('status_messages.field.stage_hint'),
            'value' => $input['stage'],
            'options' => array_combine($stages, $stageTexts),
            'error' => $error('stage'),
            'isFocused' => $firstError === 'stage',
        ]) ?>
        <?= $view->partial('textarea', [
            'name' => 'body',
            'label' => t('status_messages.field.body'),
            'hint' => t('status_messages.field.body_hint'),
            'value' => $input['body'],
            'rows' => 5,
            'error' => $error('body'),
            'isFocused' => $firstError === 'body',
        ]) ?>
        <div class="actions">
            <button class="button" type="submit"><?= e(t('status_messages.publish')) ?></button>
            <a class="button is-secondary" href="<?= e(url($back)) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>

    <?php if (!$isNew): ?>
    <section class="box" aria-labelledby="updates-title">
        <div class="box__head"><h2 id="updates-title"><?= e(t('status_messages.published')) ?></h2></div>
        <div class="box__body"><?= $view->partial('status-updates', ['updates' => $message['updates']]) ?></div>
    </section>
    <section class="box entry" aria-labelledby="delete-title">
        <div class="entry__text">
            <h2 id="delete-title"><?= e(t('status_messages.delete_section')) ?></h2>
            <p class="small muted"><?= e(t('status_messages.delete_text')) ?></p>
        </div>
        <a class="button is-danger" href="<?= e(url("$action/delete")) ?>"><?= e(t('monitors.delete')) ?></a>
    </section>
    <?php endif; ?>
</div>
</div>
