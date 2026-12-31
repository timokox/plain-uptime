<?php

declare(strict_types=1);

$title = t('transfer.title');
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p class="muted"><?= e(t('transfer.text')) ?></p>
    </header>
    <?php if ($importedCount !== null): ?>
    <?= $view->partial('alert', [
        'kind' => 'up',
        'text' => t($importedCount === 1 ? 'transfer.imported_one' : 'transfer.imported_other', ['count' => $importedCount]),
        'link' => [url('/') => t('overview.title')],
    ]) ?>
    <?php endif; ?>

    <section class="box" aria-labelledby="export-title">
        <div class="box__head"><h2 id="export-title"><?= e(t('transfer.export')) ?></h2></div>
        <div class="box__body">
            <?php if ($hasMonitors): ?>
            <p><?= e(t('transfer.export_text')) ?></p>
            <a class="button" href="<?= e(url('/system/transfer/export')) ?>"><?= e(t('transfer.export_submit')) ?></a>
            <?php else: ?>
            <p><?= e(t('transfer.export_empty')) ?></p>
            <?php endif; ?>
        </div>
    </section>

    <section class="box" aria-labelledby="import-title">
        <div class="box__head"><h2 id="import-title"><?= e(t('transfer.import')) ?></h2></div>
        <form class="box__body form" method="post" enctype="multipart/form-data" action="<?= e(url('/system/transfer/preview')) ?>">
            <?= $view->partial('csrf') ?>
            <p><?= e(t('transfer.import_text')) ?></p>
            <div class="field">
                <label class="field__label" for="file"><?= e(t('transfer.file')) ?></label>
                <p class="field__hint" id="file-hint"><?= e(t('transfer.file_hint', ['max' => $maxMonitors])) ?></p>
                <input class="field__input" id="file" name="file" type="file" accept=".json,application/json" required
                    aria-describedby="file-hint<?= $error === null ? '' : ' file-error' ?>"<?php if ($error !== null): ?> aria-invalid="true" autofocus<?php endif; ?>>
                <?php if ($error !== null): ?>
                <p class="field__error" id="file-error"><?= $view->partial('icons/error') ?><span><?= e(t("transfer.error.$error", ['max' => $maxMonitors])) ?></span></p>
                <?php endif; ?>
            </div>
            <button class="button" type="submit"><?= e(t('transfer.preview')) ?></button>
        </form>
    </section>
</div>
</div>
