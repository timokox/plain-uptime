<?php

declare(strict_types=1);

use App\Stats\Statistics;

// Expects $slots (slot => "up", "down" or "maintenance"), see Statistics::history().
$counts = array_count_values($slots);
[$failed, $maintained] = [$counts['down'] ?? 0, $counts['maintenance'] ?? 0];
$text = match (true) {
    count($slots) === $maintained => t('overview.history_none'),
    $failed === 0 => t('overview.history_ok'),
    default => t('overview.history_failed', ['failed' => $failed, 'total' => Statistics::HISTORY_SLOTS]),
};
if ($maintained > 0) {
    $text .= ', ' . t('overview.history_maintenance', ['count' => $maintained]);
}
?>
<div class="history" role="img" aria-label="<?= e($text) ?>">
    <?php for ($slot = 0; $slot < Statistics::HISTORY_SLOTS; $slot++): ?><i<?php if (($slots[$slot] ?? 'none') !== 'up'): ?> class="is-<?= e($slots[$slot] ?? 'none') ?>"<?php endif; ?>></i><?php endfor; ?>

</div>
