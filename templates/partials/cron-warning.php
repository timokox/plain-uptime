<?php

declare(strict_types=1);

// Expects $cron (CronStatus), $isTooSlow for at least one monitor and $hasLink to the page of the cron job.
$warning = match (true) {
    $cron->state === 'never' => t('cron.never'),
    $cron->state === 'missing' => t('cron.missing', ['time' => formatTime($cron->lastRunAt)]),
    $isTooSlow => t('cron.too_slow', ['minutes' => $cron->intervalMinutes()]),
    default => null,
};
?>
<?php if ($warning !== null): ?>
<?= $view->partial('alert', [
    'kind' => 'warning',
    'text' => $warning,
    'link' => $hasLink ? [url('/system') => t('cron.open_system')] : [],
]) ?>
<?php endif; ?>
