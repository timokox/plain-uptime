<?php

declare(strict_types=1);

// Expects $state of a monitor and $outcome of its latest check (true, false or null for none).
// Until incidents decide about the state, the latest check says more than "pending".
$shown = $state === 'pending' && $outcome !== null ? ($outcome ? 'up' : 'down') : $state;
$text = $shown === $state ? t("monitors.state.$state") : t($outcome ? 'check.ok' : 'check.failed');
$icon = ['up' => 'check', 'down' => 'error', 'paused' => 'pause'][$shown] ?? 'pending';
?>
<span class="state is-<?= e($shown) ?>"><?= $view->partial("icons/$icon") ?><?= e($text) ?></span>
