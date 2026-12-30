<?php

declare(strict_types=1);

// Expects $state of a monitor.
$icon = ['up' => 'check', 'down' => 'error', 'paused' => 'pause'][$state] ?? 'pending';
?>
<span class="state is-<?= e($state) ?>"><?= $view->partial("icons/$icon") ?><?= e(t("monitors.state.$state")) ?></span>
