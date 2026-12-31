<?php

declare(strict_types=1);

$title = t('two_factor.new_codes.title');
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <?= $view->partial('alert', ['kind' => 'warning', 'text' => t('two_factor.new_codes.once')]) ?>
        <p><?= e(t('two_factor.new_codes.text')) ?></p>
    </header>
    <div class="box box__body">
        <pre class="code"><code><?= e(implode("\n", $codes)) ?></code></pre>
        <a class="button" href="<?= e(url('/profile/two-factor')) ?>"><?= e(t('two_factor.new_codes.done')) ?></a>
    </div>
</div>
</div>
