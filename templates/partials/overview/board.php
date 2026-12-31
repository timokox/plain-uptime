<?php

declare(strict_types=1);

use App\Stats\Statistics;

$start = Statistics::historyStart($now);
$percent = static fn (?float $uptime): string => $uptime === null ? '–' : t('stats.percent', ['number' => formatNumber($uptime, $uptime === 100.0 ? 0 : 2)]);
$hasGroups = $groups !== [];
?>
<div class="stack" id="overview-board" data-live>
    <?php if ($shown === []): ?>
    <div class="box empty">
        <p><?= e(t('overview.no_match')) ?></p>
        <a class="button is-secondary" href="<?= e(url('/')) ?>"><?= e(t('overview.show_all')) ?></a>
    </div>
    <?php else: ?>
    <div class="box board">
        <div class="board__axis" aria-hidden="true">
            <span><?= e(t('monitors.state_label')) ?></span>
            <span><?= e(t('incidents.monitor')) ?></span>
            <span class="board__times">
                <?php for ($hours = 0; $hours < 24; $hours += 6): ?><span><?= e(formatClock($start + $hours * 3600)) ?></span><?php endfor; ?><span><?= e(t('overview.now')) ?></span>
            </span>
            <span><?= e(t('stats.days.1')) ?></span>
            <span><?= e(t('stats.days.30')) ?></span>
            <span><?= e(t('overview.response')) ?></span>
        </div>
        <?php foreach ($shown as $group => $monitors): ?>
        <?php $down = count(array_filter($monitors, static fn (array $monitor): bool => $monitor['state'] === 'down')); ?>
        <?php if ($hasGroups): ?>
        <div class="board__group">
            <h2><?= e((string) $group === '' ? t('overview.no_group') : $group) ?></h2>
            <span class="small muted"><?= e(count($monitors)) ?><?php if ($down > 0): ?>, <?= e(t($down === 1 ? 'overview.group_down_one' : 'overview.group_down_other', ['count' => $down])) ?><?php endif; ?></span>
        </div>
        <?php endif; ?>
        <ul class="board__rows">
            <?php foreach ($monitors as $monitor): ?>
            <?php $response = ($day[$monitor['id']] ?? null)?->averageMs(); ?>
            <li class="row is-<?= e($monitor['state']) ?>">
                <div class="row__state"><?= $view->partial('state', ['state' => $monitor['state'], 'isShort' => true]) ?><?php if (isset($maintenance[$monitor['id']]) && $monitor['state'] !== 'paused'): ?>

                    <span class="row__note"><?= e($monitor['state'] === 'maintenance' ? t('maintenance.until', ['time' => formatTimeFrom($now, $maintenance[$monitor['id']])]) : t('maintenance.during')) ?></span><?php endif; ?></div>
                <div class="row__name">
                    <a href="<?= e(url("/monitors/{$monitor['id']}")) ?>"><?= e($monitor['name']) ?></a>
                    <span class="row__target"><?= e($monitor['target'] !== '' ? $monitor['target'] : t("monitors.type.{$monitor['type']}")) ?></span>
                </div>
                <?= $view->partial('history', ['slots' => $history[$monitor['id']] ?? []]) ?>
                <div><span class="row__label"><?= e(t('stats.days.1')) ?></span><?= e($percent(($day[$monitor['id']] ?? null)?->uptime())) ?></div>
                <div><span class="row__label"><?= e(t('stats.days.30')) ?></span><?= e($percent(($month[$monitor['id']] ?? null)?->uptime())) ?></div>
                <div><span class="row__label"><?= e(t('overview.response')) ?></span><?= e($response === null ? '–' : t('check.milliseconds', ['count' => $response])) ?></div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endforeach; ?>
    </div>
    <p class="legend">
        <span><span class="history" aria-hidden="true"><i></i></span><?= e(t('overview.legend.up')) ?></span>
        <span><span class="history" aria-hidden="true"><i class="is-down"></i></span><?= e(t('overview.legend.down')) ?></span>
        <span><span class="history" aria-hidden="true"><i class="is-maintenance"></i></span><?= e(t('overview.legend.maintenance')) ?></span>
        <span><span class="history" aria-hidden="true"><i class="is-none"></i></span><?= e(t('overview.legend.none')) ?></span>
        <span><?= e(t('overview.legend.figures')) ?></span>
    </p>
    <?php endif; ?>
</div>
