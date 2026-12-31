<?php

declare(strict_types=1);

// Expects $incidents, $hasMonitor (whether to show which monitor it was) and $labelledBy (ID of the heading).
?>
<div class="table-scroll" tabindex="0" role="region" aria-labelledby="<?= e($labelledBy) ?>">
    <table class="table is-stacked">
        <thead>
            <tr>
                <?php if ($hasMonitor): ?>
                <th scope="col"><?= e(t('incidents.monitor')) ?></th>
                <?php endif; ?>
                <th scope="col"><?= e(t('incidents.started_at')) ?></th>
                <th scope="col"><?= e(t('incidents.ended_at')) ?></th>
                <th scope="col"><?= e(t('incidents.duration')) ?></th>
                <th scope="col"><?= e(t('incidents.cause')) ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($incidents as $incident): ?>
            <tr>
                <?php if ($hasMonitor): ?>
                <td><a href="<?= e(url("/monitors/{$incident['monitor_id']}")) ?>"><?= e($incident['monitor_name']) ?></a></td>
                <?php endif; ?>
                <td class="is-short" data-label="<?= e(t('incidents.started_at')) ?>"><?= e(formatTime($incident['started_at'])) ?></td>
                <td class="is-short" data-label="<?= e(t('incidents.ended_at')) ?>">
                    <?php if ($incident['ended_at'] === null): ?>
                    <span class="state is-down"><?= $view->partial('icons/error') ?><?= e(t('incidents.ongoing')) ?></span>
                    <?php else: ?>
                    <?= e(formatTime($incident['ended_at'])) ?>
                    <span class="table__note"><?= e(t("incidents.end_reason.{$incident['end_reason']}")) ?></span>
                    <?php endif; ?>
                </td>
                <td class="is-short" data-label="<?= e(t('incidents.duration')) ?>"><?= e(formatDuration($incident['duration_seconds'])) ?></td>
                <td data-label="<?= e(t('incidents.cause')) ?>">
                    <?= e(t("check.error.{$incident['cause']}")) ?>
                    <?php if ($incident['detail'] !== null): ?>
                    <span class="table__note"><?= e($incident['detail']) ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
