<?php

declare(strict_types=1);

$title = t('two_factor.title');
$forms = [
    ['field' => 'codes_password', 'action' => '/profile/two-factor/codes', 'text' => 'codes', 'button' => 'button'],
    ['field' => 'disable_password', 'action' => '/profile/two-factor/disable', 'text' => 'disable', 'button' => 'button is-danger'],
];
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <?= $view->partial('alert', ['kind' => 'up', 'text' => t('two_factor.is_on')]) ?>
        <?php if ($codeCount <= 3): ?>
        <?= $view->partial('alert', ['kind' => 'warning', 'text' => t('two_factor.few_codes')]) ?>
        <?php endif; ?>
    </header>

    <?php foreach ($forms as $form): ?>
    <section class="box" aria-labelledby="<?= e($form['text']) ?>-title">
        <div class="box__head"><h2 id="<?= e($form['text']) ?>-title"><?= e(t("two_factor.{$form['text']}.title")) ?></h2></div>
        <form class="box__body form" method="post" action="<?= e(url($form['action'])) ?>">
            <?= $view->partial('csrf') ?>
            <p><?= e(t("two_factor.{$form['text']}.text", ['count' => $codeCount])) ?></p>
            <?= $view->partial('field', [
                'name' => $form['field'],
                'type' => 'password',
                'label' => t('two_factor.field.password'),
                'value' => '',
                'hint' => null,
                'error' => isset($errors[$form['field']]) ? t($errors[$form['field']]) : null,
                'autocomplete' => 'current-password',
                'isFocused' => isset($errors[$form['field']]),
            ]) ?>
            <button class="<?= e($form['button']) ?>" type="submit"><?= e(t("two_factor.{$form['text']}.submit")) ?></button>
        </form>
    </section>
    <?php endforeach; ?>
</div>
</div>
