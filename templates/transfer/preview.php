<?php

declare(strict_types=1);

$title = t('transfer.preview_title');
$skippedCount = count($imported) - $newCount;
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t('transfer.summary', ['new' => $newCount, 'skipped' => $skippedCount])) ?></p>
    </header>

    <section class="box" aria-labelledby="monitors-title">
        <h2 class="visually-hidden" id="monitors-title"><?= e(t('monitors.title')) ?></h2>
        <ul class="checks">
            <?php foreach ($imported as $monitor): ?>
            <li class="checks__item">
                <span class="checks__label"><?= e($monitor->name === '' ? t('transfer.unnamed') : $monitor->name) ?></span>
                <?php if ($monitor->isNew()): ?>
                <span class="state is-up"><?= $view->partial('icons/check') ?><?= e(t('transfer.state.new')) ?></span>
                <?php elseif ($monitor->isKnown): ?>
                <span class="state"><?= $view->partial('icons/pause') ?><?= e(t('transfer.state.known')) ?></span>
                <?php else: ?>
                <span class="state is-down"><?= $view->partial('icons/error') ?><?= e(t('transfer.state.invalid')) ?></span>
                <?php endif; ?>
                <?php if ($monitor->type !== ''): ?>
                <span class="checks__text"><?= e(t("monitors.type.{$monitor->type}")) ?><?php if ($monitor->target !== ''): ?> · <?= e($monitor->target) ?><?php endif; ?></span>
                <?php endif; ?>
                <?php foreach ($monitor->errors as $field => $error): ?>
                <span class="checks__text"><code><?= e($field) ?></code>: <?= e(t($error)) ?></span>
                <?php endforeach; ?>
                <?php if ($monitor->isNew() && $monitor->isWithoutCredentials): ?>
                <span class="checks__text"><?= e(t('transfer.note.credentials')) ?></span>
                <?php elseif ($monitor->isNew() && $monitor->isPaused): ?>
                <span class="checks__text"><?= e(t('transfer.note.paused')) ?></span>
                <?php endif; ?>
                <?php if ($monitor->isNew() && $monitor->type === 'heartbeat'): ?>
                <span class="checks__text"><?= e(t('transfer.note.heartbeat')) ?></span>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <form class="actions" method="post" action="<?= e(url('/system/transfer/import')) ?>">
        <?php if ($newCount > 0): ?>
        <?= $view->partial('csrf') ?>
        <input type="hidden" name="json" value="<?= e($json) ?>">
        <button class="button" type="submit"><?= e(t($newCount === 1 ? 'transfer.submit_one' : 'transfer.submit_other', ['count' => $newCount])) ?></button>
        <?php endif; ?>
        <a class="button is-secondary" href="<?= e(url('/system/transfer')) ?>"><?= e(t('monitors.cancel')) ?></a>
    </form>
</div>
</div>
