<?php

declare(strict_types=1);

$title = t('system.data.title');
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p class="muted"><?= e(t('system.data.text')) ?></p>
    </header>
    <?php if ($isSaved): ?>
    <?= $view->partial('alert', ['kind' => 'up', 'text' => t('system.data.saved')]) ?>
    <?php endif; ?>

    <form class="box box__body form" method="post" action="<?= e(url('/system/data')) ?>">
        <?= $view->partial('csrf') ?>
        <?= $view->partial('select', [
            'name' => 'kept_days',
            'label' => t('system.data.kept_days'),
            'hint' => t('system.data.kept_days_hint'),
            'value' => (string) $keptDays,
            'options' => array_combine($keptDaysOptions, array_map(
                static fn (int $days): string => t('system.data.days', ['count' => $days]),
                $keptDaysOptions,
            )),
            'error' => null,
            'isFocused' => false,
        ]) ?>
        <button class="button" type="submit"><?= e(t('monitors.save')) ?></button>
    </form>
</div>
</div>
