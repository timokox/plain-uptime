<?php

declare(strict_types=1);

$pages = [
    '/channels' => 'channels.title',
    '/status-pages' => 'status_pages.title',
    '/maintenance' => 'maintenance.title',
    '/mail' => 'mail.title',
    '/system' => 'system.cron_title',
    '/system/data' => 'system.data.title',
    '/system/transfer' => 'transfer.title',
    '/system/info' => 'info.title',
    '/profile' => 'profile.title',
];
// The longest match counts, because /system/data also starts with /system.
$current = array_find(
    array_reverse(array_keys($pages)),
    static fn (string $page): bool => $path === $page || str_starts_with($path, "$page/"),
);
?>
<nav class="settings__nav" aria-label="<?= e(t('settings.title')) ?>">
    <?php foreach ($pages as $page => $text): ?>
    <a href="<?= e(url($page)) ?>"<?php if ($page === $current): ?> aria-current="true"<?php endif; ?>><?= e(t($text)) ?></a>
    <?php endforeach; ?>
</nav>
