<?php

declare(strict_types=1);

// Expects $facts (label => text).
?>
<dl class="facts">
    <?php foreach ($facts as $label => $text): ?>
    <div class="facts__row">
        <dt><?= e($label) ?></dt>
        <dd><?= e($text) ?></dd>
    </div>
    <?php endforeach; ?>
</dl>
