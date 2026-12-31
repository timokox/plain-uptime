<?php

declare(strict_types=1);

$down = $counts['down'] ?? 0;
$maintained = $counts['maintenance'] ?? 0;
$headline = match (true) {
    $total === 0 => t('overview.headline.empty'),
    $down > 0 => t($total === 1 ? 'overview.headline.down_only' : ($down === 1 ? 'overview.headline.down_one' : 'overview.headline.down_other'), ['down' => $down, 'total' => $total]),
    // Without the cron job nobody knows.
    $cron->state !== 'running' => t('overview.headline.unchecked'),
    ($counts['paused'] ?? 0) === $total => t('overview.headline.paused'),
    $maintained > 0 => t($total === 1 ? 'overview.headline.maintenance_only' : 'overview.headline.maintenance', ['count' => $maintained, 'total' => $total]),
    !isset($counts['up']) => t('overview.headline.pending'),
    default => t('overview.headline.up'),
};
?>
<div class="head__text" id="overview-headline" data-live>
    <h1><?= e($headline) ?></h1>
    <?php if ($cron->lastRunAt !== null): ?>
    <p class="muted"><?= e(t('overview.last_run', ['time' => formatTime($cron->lastRunAt)])) ?></p>
    <?php endif; ?>
</div>
