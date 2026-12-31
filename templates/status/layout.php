<?php

declare(strict_types=1);

// Layout of the public pages: no script, no login and no link to the administration. Expects $isIndexed and $styleAddress (or null).
?>
<!DOCTYPE html>
<html lang="<?= e(t('meta.lang')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if (!$isIndexed): ?>
    <meta name="robots" content="noindex">
    <?php endif; ?>
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/components.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/status.css')) ?>">
    <?php if ($styleAddress !== null): ?>
    <link rel="stylesheet" href="<?= e($styleAddress) ?>">
    <?php endif; ?>
</head>
<body>
<?= $content ?>
</body>
</html>
