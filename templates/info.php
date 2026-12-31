<?php

declare(strict_types=1);

use App\Install\SystemCheck;

$title = t('info.title');
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
    </header>

    <section class="box" aria-labelledby="versions-title">
        <div class="box__head"><h2 id="versions-title"><?= e(t('info.versions')) ?></h2></div>
        <?= $view->partial('facts', ['facts' => $versions]) ?>
    </section>

    <section class="box" aria-labelledby="database-title">
        <div class="box__head"><h2 id="database-title"><?= e(t('info.database')) ?></h2></div>
        <?= $view->partial('facts', ['facts' => [
            t('info.size') => formatBytes($databaseBytes),
            t('monitors.title') => $monitorCount,
            t('info.results') => $resultCount,
        ]]) ?>
        <p class="box__foot small"><a href="<?= e(url('/system/data')) ?>"><?= e(t('system.data.title')) ?></a></p>
    </section>

    <section class="box" aria-labelledby="checks-title">
        <div class="box__head"><h2 id="checks-title"><?= e(t('install.checks_title')) ?></h2></div>
        <?php if ($checks === null): ?>
        <div class="box__body"><p><?= e(t('info.check_text', ['address' => SystemCheck::OUTGOING_URL])) ?></p></div>
        <?php else: ?>
        <?= $view->partial('checks', ['checks' => $checks]) ?>
        <?php endif; ?>
        <p class="box__foot"><a class="button is-secondary" href="<?= e(url('/system/info', ['check' => 1])) ?>"><?= e(t($checks === null ? 'info.check' : 'install.check_again')) ?></a></p>
    </section>

    <section class="box" aria-labelledby="log-title">
        <div class="box__head"><h2 id="log-title"><?= e(t('info.log')) ?></h2></div>
        <div class="box__body">
            <?php if ($log === null): ?>
            <p><?= e(t('info.log_empty')) ?></p>
            <?php else: ?>
            <p><?= e(t('info.log_text', ['count' => count($log['lines']), 'file' => "storage/logs/{$log['name']}"])) ?></p>
            <pre class="code is-log" tabindex="0" role="region" aria-labelledby="log-title"><code><?= e(implode("\n", $log['lines'])) ?></code></pre>
            <?php endif; ?>
        </div>
    </section>
</div>
</div>
