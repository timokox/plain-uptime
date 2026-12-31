<?php

declare(strict_types=1);

// Expects $state of a monitor. $isShort is optional, for narrow columns.
$icon = ['up' => 'check', 'down' => 'error', 'paused' => 'pause'][$state] ?? 'pending';
?>
<span class="state is-<?= e($state) ?>"><?= $view->partial("icons/$icon") ?><?= e(t(($isShort ?? false) && $state === 'pending' ? 'monitors.state_pending_short' : "monitors.state.$state")) ?></span>
