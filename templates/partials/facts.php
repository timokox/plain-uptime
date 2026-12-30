<?php

declare(strict_types=1);

// Expects $facts (label => text). For longer labels than the narrow list on other pages.
?>
<dl class="facts is-wide">
    <?php foreach ($facts as $label => $text): ?>
    <div class="facts__row">
        <dt><?= e($label) ?></dt>
        <dd><?= e($text) ?></dd>
    </div>
    <?php endforeach; ?>
</dl>
