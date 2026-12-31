<?php

declare(strict_types=1);

// Expects $checks (list of CheckResult).
$icons = ['ok' => 'check', 'warning' => 'warning', 'error' => 'error'];
$states = ['ok' => 'is-up', 'warning' => 'is-warning', 'error' => 'is-down'];
?>
<ul class="checks">
    <?php foreach ($checks as $check): ?>
    <li class="checks__item">
        <span class="checks__label"><?= e(t("install.check.{$check->name}.label")) ?></span>
        <span class="state <?= e($states[$check->status->value]) ?>"><?= $view->partial('icons/' . $icons[$check->status->value]) ?><?= e(t("install.status.{$check->status->value}")) ?></span>
        <span class="checks__text"><?= e(t("install.check.{$check->name}.{$check->textKey}", $check->params)) ?></span>
    </li>
    <?php endforeach; ?>
</ul>
