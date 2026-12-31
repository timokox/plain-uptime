<?php

declare(strict_types=1);

$title = t('system.cron_title');
$minutes = $cron->intervalMinutes();
$interval = match ($minutes) {
    null => t('system.interval_unknown'),
    1 => t('system.interval_one'),
    default => t('system.interval_other', ['minutes' => $minutes]),
};
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
    </header>

    <?php if ($cron->state === 'running'): ?>
    <?= $view->partial('alert', ['kind' => 'up', 'text' => t('cron.running')]) ?>
    <?php endif; ?>
    <?= $view->partial('cron-warning', ['cron' => $cron, 'isTooSlow' => $isCronTooSlow, 'hasLink' => false]) ?>
    <?php if ($cron->lastRunAt !== null): ?>
    <div class="box">
        <?= $view->partial('facts', ['facts' => [
            t('system.last_run') => formatTime($cron->lastRunAt),
            t('system.interval') => $interval,
        ]]) ?>
    </div>
    <?php endif; ?>

    <?php if ($messages !== [] || $isRetried): ?>
    <section class="box" aria-labelledby="messages-title">
        <div class="box__head"><h2 id="messages-title"><?= e(t('system.messages.title')) ?></h2></div>
        <?php if ($isRetried): ?>
        <div class="box__body"><?= $view->partial('alert', ['kind' => 'up', 'text' => t('system.messages.retried')]) ?></div>
        <?php endif; ?>
        <?php if ($messages !== []): ?>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="messages-title">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('monitors.checked_at')) ?></th>
                        <th scope="col"><?= e(t('system.messages.message')) ?></th>
                        <th scope="col"><?= e(t('system.messages.channel')) ?></th>
                        <th scope="col"><?= e(t('check.reason')) ?></th>
                        <th scope="col"><?= e(t('system.messages.next')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($messages as $message): ?>
                    <tr>
                        <td><?= e(formatTime($message['created_at'])) ?></td>
                        <td><?= e(t('notify.' . str_replace('monitor.', '', $message['event']) . '.name')) ?><span class="table__note"><?= e($message['monitor_name']) ?></span></td>
                        <td><a href="<?= e(url("/channels/{$message['channel_id']}")) ?>"><?= e($message['channel_name']) ?></a></td>
                        <td>
                            <?= e(t("notify.error.{$message['error']}")) ?>
                            <?php if ($message['error_detail'] !== null): ?>
                            <span class="table__note"><?= e($message['error_detail']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($message['status'] === 'failed'): ?>
                            <form method="post" action="<?= e(url("/system/messages/{$message['id']}/retry")) ?>">
                                <?= $view->partial('csrf') ?>
                                <button class="link-button" type="submit"><?= e(t('system.messages.retry')) ?></button>
                            </form>
                            <?php else: ?>
                            <?= e(formatTime($message['next_attempt_at'])) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="box" aria-labelledby="setup-title">
        <div class="box__head"><h2 id="setup-title"><?= e(t('system.setup_title')) ?></h2></div>
        <div class="box__body">
            <p><?= e(t('system.setup_text')) ?></p>
            <?= $view->partial('cron-setup', ['cronCommand' => $cronCommand, 'cronUrl' => $cronUrl]) ?>
        </div>
    </section>

    <?php if ($runs !== []): ?>
    <section class="box" aria-labelledby="runs-title">
        <div class="box__head"><h2 id="runs-title"><?= e(t('system.runs_title')) ?></h2></div>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="runs-title">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('system.started_at')) ?></th>
                        <th scope="col"><?= e(t('system.source')) ?></th>
                        <th scope="col"><?= e(t('system.duration')) ?></th>
                        <th scope="col"><?= e(t('system.checked')) ?></th>
                        <th scope="col"><?= e(t('system.remaining')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($runs as $run): ?>
                    <tr>
                        <td><?= e(formatTime($run['started_at'])) ?></td>
                        <td><?= e(t("system.source_{$run['source']}")) ?></td>
                        <?php if ($run['duration_ms'] === null): ?>
                        <td colspan="3"><?= e(t('system.unfinished')) ?></td>
                        <?php else: ?>
                        <td><?= e(t('system.seconds', ['count' => formatNumber($run['duration_ms'] / 1000, 1)])) ?></td>
                        <td><?= e($run['checked']) ?></td>
                        <td><?= e($run['remaining']) ?></td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
</div>
</div>
