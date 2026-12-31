<?php

declare(strict_types=1);

// Everything on the overview that changes by itself, for auto-refresh.js. Expects the data of OverviewController.
$data = compact(
    'counts', 'total', 'groups', 'shown', 'filter', 'maintenance', 'ongoing', 'brokenChannels', 'history', 'day', 'month', 'cron', 'isCronTooSlow', 'now',
);
?>
<?php foreach (['headline', 'alerts', 'states', 'board'] as $part): ?>
<?= $view->partial("overview/$part", $data) ?>
<?php endforeach; ?>
