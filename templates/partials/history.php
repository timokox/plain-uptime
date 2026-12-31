<?php

declare(strict_types=1);

use App\Stats\Statistics;

// Expects $slots (slot => whether all checks succeeded), see Statistics::history().
$failed = count(array_filter($slots, static fn (bool $isOk): bool => !$isOk));
$text = match (true) {
    $slots === [] => t('overview.history_none'),
    $failed === 0 => t('overview.history_ok'),
    default => t('overview.history_failed', ['failed' => $failed, 'total' => Statistics::HISTORY_SLOTS]),
};
?>
<div class="history" role="img" aria-label="<?= e($text) ?>">
    <?php for ($slot = 0; $slot < Statistics::HISTORY_SLOTS; $slot++): ?><i<?php if (!isset($slots[$slot])): ?> class="is-none"<?php elseif (!$slots[$slot]): ?> class="is-down"<?php endif; ?>></i><?php endfor; ?>

</div>
