<?php

declare(strict_types=1);

use App\Core\Config;

// $path is missing on the pages before the login.
$path ??= '';
$area = match (true) {
    $path === '/' || str_starts_with($path, '/monitors') => 'overview',
    str_starts_with($path, '/incidents') => 'incidents',
    $path === '/profile' || str_starts_with($path, '/profile/') => 'account',
    in_array(explode('/', $path)[1] ?? '', ['channels', 'mail', 'maintenance', 'status-pages', 'system'], true) => 'settings',
    default => null,
};
$current = static fn (string $name): string => $name === $area ? ' aria-current="true"' : '';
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
        <div class="site-header__inner">
            <a class="site-header__name" href="<?= e(url('/')) ?>"><?= e(Config::get('name')) ?></a>
            <?php if (isset($currentUser)): ?>
            <nav class="site-nav site-nav--main" aria-label="<?= e(t('layout.main')) ?>">
                <a href="<?= e(url('/')) ?>"<?= $current('overview') ?>><?= e(t('overview.title')) ?></a>
                <a href="<?= e(url('/incidents')) ?>"<?= $current('incidents') ?>><?= e(t('incidents.title')) ?></a>
                <a href="<?= e(url('/channels')) ?>"<?= $current('settings') ?>><?= e(t('settings.title')) ?></a>
            </nav>
            <nav class="site-nav" aria-label="<?= e(t('layout.account')) ?>">
                <a class="site-nav__user" href="<?= e(url('/profile')) ?>"<?= $current('account') ?>><?= e($currentUser['username']) ?></a>
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= $view->partial('csrf') ?>
                    <button type="submit"><?= e(t('layout.log_out')) ?></button>
                </form>
            </nav>
            <?php endif; ?>
        </div>
    </header>
    <main class="site-main" id="main" tabindex="-1">
<?= $content ?>
    </main>
</body>
</html>
