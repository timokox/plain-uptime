<?php

declare(strict_types=1);

use App\Core\Config;
?>
<!DOCTYPE html>
<html lang="<?= e(t('meta.lang')) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php if ($title !== ''): ?><?= e($title) ?> – <?php endif; ?><?= e(Config::get('name')) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/components.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/pages.css')) ?>">
</head>
<body>
    <a class="skip-link" href="#main"><?= e(t('layout.skip_to_content')) ?></a>
    <header class="site-header">
        <a class="site-header__name" href="<?= e(url('/')) ?>"><?= e(Config::get('name')) ?></a>
    </header>
    <main id="main" tabindex="-1">
<?= $content ?>
    </main>
</body>
</html>
