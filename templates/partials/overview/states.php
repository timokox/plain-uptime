<?php

declare(strict_types=1);

$choices = ['' => $total, 'down' => $counts['down'] ?? 0, 'up' => $counts['up'] ?? 0, 'maintenance' => $counts['maintenance'] ?? 0, 'paused' => $counts['paused'] ?? 0, 'pending' => $counts['pending'] ?? 0];
// Empty states only take up room, unless one of them is chosen.
$choices = array_filter(
    $choices,
    static fn (int $count, string $state): bool => $count > 0 || $state === $filter->state,
    ARRAY_FILTER_USE_BOTH,
);
?>
<nav class="choice" id="overview-states" data-live aria-label="<?= e(t('overview.filter_state')) ?>">
    <?php foreach ($choices as $state => $count): ?>
    <a href="<?= e(url('/', $filter->query(['state' => $state]))) ?>"<?php if ($state === $filter->state): ?> aria-current="true"<?php endif; ?>><?= e(t($state === '' ? 'overview.all' : "overview.state.$state")) ?> <?= e($count) ?></a>
    <?php endforeach; ?>
</nav>
