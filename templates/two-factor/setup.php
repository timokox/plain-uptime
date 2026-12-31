<?php

declare(strict_types=1);

$title = t('two_factor.title');
$margin = 4;
$box = -$margin . ' ' . -$margin . ' ' . ($size + 2 * $margin) . ' ' . ($size + 2 * $margin);
$fields = [
    ['name' => 'code', 'type' => 'text', 'autocomplete' => 'one-time-code', 'hint' => t('two_factor.code_hint')],
    ['name' => 'password', 'type' => 'password', 'autocomplete' => 'current-password', 'hint' => null],
];
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p><?= e(t('two_factor.text')) ?></p>
    </header>

    <form class="box box__body form" method="post" action="<?= e(url('/profile/two-factor')) ?>">
        <?= $view->partial('csrf') ?>
        <ol class="steps">
            <li><?= e(t('two_factor.step_app')) ?></li>
            <li><?= e(t('two_factor.step_scan')) ?>
                <svg class="qr" viewBox="<?= e($box) ?>" role="img" aria-label="<?= e(t('two_factor.qr')) ?>" shape-rendering="crispEdges">
                    <rect x="<?= e(-$margin) ?>" y="<?= e(-$margin) ?>" width="100%" height="100%" fill="#fff"/>
                    <path d="<?= e($path) ?>" fill="#000"/>
                </svg>
                <p><a href="<?= e($uri) ?>"><?= e(t('two_factor.open_app')) ?></a></p>
                <p><?= e(t('two_factor.key')) ?></p>
                <pre class="code"><code><?= e($secret) ?></code></pre></li>
            <li><?= e(t('two_factor.step_confirm')) ?></li>
        </ol>
        <?php foreach ($fields as $field): ?>
        <?= $view->partial('field', $field + [
            'label' => t("two_factor.field.{$field['name']}"),
            'value' => '',
            'error' => isset($errors[$field['name']]) ? t($errors[$field['name']]) : null,
            'isFocused' => array_key_first($errors) === $field['name'],
        ]) ?>
        <?php endforeach; ?>
        <button class="button" type="submit"><?= e(t('two_factor.enable')) ?></button>
    </form>
</div>
</div>
