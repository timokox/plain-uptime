<?php

declare(strict_types=1);

// Expects $page, $logo (see LogoStore::find(), or null) and $logoAddress.
?>
<header class="status-header">
    <div class="status-header__inner">
        <?php if ($logo !== null): ?>
        <img class="status-header__logo" src="<?= e($logoAddress) ?>" width="<?= e($logo['width']) ?>" height="<?= e($logo['height']) ?>" alt="">
        <?php endif; ?>
        <h1><?= e($page['title']) ?></h1>
    </div>
</header>
