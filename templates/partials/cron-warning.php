<?php

declare(strict_types=1);

// Expects $cron (CronStatus), $isTooSlow for at least one monitor and $hasLink to the system page.
$warning = match (true) {
    $cron->state === 'never' => t('cron.never'),
    $cron->state === 'missing' => t('cron.missing', ['time' => formatTime($cron->lastRunAt)]),
    $isTooSlow => t('cron.too_slow', ['minutes' => $cron->intervalMinutes()]),
    default => null,
};
?>
<?php if ($warning !== null): ?>
<p class="alert is-warning"><?= $view->partial('icons/warning') ?><span><?= e($warning) ?><?php if ($hasLink): ?> <a href="<?= e(url('/system')) ?>"><?= e(t('cron.open_system')) ?></a><?php endif; ?></span></p>
<?php endif; ?>
