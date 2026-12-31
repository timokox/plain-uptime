<?php

declare(strict_types=1);

$title = t('system.title');
$minutes = $cron->intervalMinutes();
$interval = match ($minutes) {
    null => t('system.interval_unknown'),
    1 => t('system.interval_one'),
    default => t('system.interval_other', ['minutes' => $minutes]),
};
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
    </header>

    <section class="page__section" aria-labelledby="cron-title">
        <h2 id="cron-title"><?= e(t('system.cron_title')) ?></h2>
        <?php if ($cron->state === 'running'): ?>
        <p class="alert is-up"><?= $view->partial('icons/check') ?><span><?= e(t('cron.running')) ?></span></p>
        <?php endif; ?>
        <?= $view->partial('cron-warning', ['cron' => $cron, 'isTooSlow' => $isCronTooSlow, 'hasLink' => false]) ?>
        <?php if ($cron->lastRunAt !== null): ?>
        <?= $view->partial('facts', ['facts' => [
            t('system.last_run') => formatTime($cron->lastRunAt),
            t('system.interval') => $interval,
        ]]) ?>
        <?php endif; ?>
    </section>

    <?php if ($messages !== [] || $isRetried): ?>
    <section class="page__section" aria-labelledby="messages-title">
        <h2 id="messages-title"><?= e(t('system.messages.title')) ?></h2>
        <?php if ($isRetried): ?>
        <p class="alert is-up" role="status"><?= $view->partial('icons/check') ?><span><?= e(t('system.messages.retried')) ?></span></p>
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

    <section class="page__section" aria-labelledby="setup-title">
        <h2 id="setup-title"><?= e(t('system.setup_title')) ?></h2>
        <p><?= e(t('system.setup_text')) ?></p>
        <?= $view->partial('cron-setup', ['cronCommand' => $cronCommand, 'cronUrl' => $cronUrl]) ?>
    </section>

    <section class="page__section" aria-labelledby="data-title">
        <h2 id="data-title"><?= e(t('system.data.title')) ?></h2>
        <?php if ($isKeptSaved): ?>
        <p class="alert is-up" role="status"><?= $view->partial('icons/check') ?><span><?= e(t('system.data.saved')) ?></span></p>
        <?php endif; ?>
        <p><?= e(t('system.data.text')) ?></p>
        <form class="form" method="post" action="<?= e(url('/system/data')) ?>">
            <?= $view->partial('csrf') ?>
            <?= $view->partial('select', [
                'name' => 'kept_days',
                'label' => t('system.data.kept_days'),
                'hint' => t('system.data.kept_days_hint'),
                'value' => (string) $keptDays,
                'options' => array_combine($keptDaysOptions, array_map(
                    static fn (int $days): string => t('system.data.days', ['count' => $days]),
                    $keptDaysOptions,
                )),
                'error' => null,
                'isFocused' => false,
            ]) ?>
            <button class="button" type="submit"><?= e(t('monitors.save')) ?></button>
        </form>
    </section>

    <?php if ($runs !== []): ?>
    <section class="page__section" aria-labelledby="runs-title">
        <h2 id="runs-title"><?= e(t('system.runs_title')) ?></h2>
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
