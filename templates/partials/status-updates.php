<?php

declare(strict_types=1);

// Expects $updates, newest first, see StatusMessageRepo::ofPage(). Used on public pages as well.
?>
<ol class="updates">
    <?php foreach ($updates as $update): ?>
    <li>
        <p><b><?= e(t("status.stage.{$update['stage']}")) ?></b> <span class="small muted"><?= e(formatTime($update['created_at'])) ?></span></p>
        <p class="updates__text"><?= e($update['body']) ?></p>
    </li>
    <?php endforeach; ?>
</ol>
