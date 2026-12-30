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
    <script type="module" src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body>
    <a class="skip-link" href="#main"><?= e(t('layout.skip_to_content')) ?></a>
    <header class="site-header">
        <a class="site-header__name" href="<?= e(url('/')) ?>"><?= e(Config::get('name')) ?></a>
        <?php if (isset($currentUser)): ?>
        <nav class="site-nav site-nav--main" aria-label="<?= e(t('layout.main')) ?>">
            <a href="<?= e(url('/monitors')) ?>"><?= e(t('monitors.title')) ?></a>
            <a href="<?= e(url('/incidents')) ?>"><?= e(t('incidents.title')) ?></a>
            <a href="<?= e(url('/channels')) ?>"><?= e(t('channels.title')) ?></a>
            <a href="<?= e(url('/system')) ?>"><?= e(t('system.title')) ?></a>
        </nav>
        <nav class="site-nav" aria-label="<?= e(t('layout.account')) ?>">
            <a href="<?= e(url('/profile')) ?>"><?= e($currentUser['username']) ?></a>
            <form method="post" action="<?= e(url('/logout')) ?>">
                <?= $view->partial('csrf') ?>
                <button class="link-button" type="submit"><?= e(t('layout.log_out')) ?></button>
            </form>
        </nav>
        <?php endif; ?>
    </header>
    <main id="main" tabindex="-1">
<?= $content ?>
    </main>
</body>
</html>
