<?php

declare(strict_types=1);

use App\Core\Config;
use App\Status\StatusReport;

$title = $page['title'];
$icons = ['up' => 'check', 'partial' => 'warning', 'down' => 'error', 'maintenance' => 'maintenance', 'paused' => 'pause'];
$percent = static fn (float $uptime): string => formatNumber($uptime, $uptime === 100.0 ? 0 : 2);
$open = array_filter($messages, static fn (array $message): bool => $message['resolved_at'] === null);
$resolved = array_filter($messages, static fn (array $message): bool => $message['resolved_at'] !== null);
$days = ['days' => StatusReport::DAYS];
?>
<?= $view->partial('status-header') ?>
<main class="status">
    <p class="health is-<?= e($health->value) ?>"><?= $view->partial('icons/' . ($icons[$health->value] ?? 'pending')) ?><b><?= e(t("status.health.{$health->value}")) ?></b></p>

    <?php if ($open !== []): ?>
    <section class="status__part" aria-labelledby="open-title">
        <h2 id="open-title"><?= e(t('status.messages_open')) ?></h2>
        <?php foreach ($open as $message): ?>
        <article class="box message is-open">
            <h3><?= e($message['title']) ?></h3>
            <?= $view->partial('status-updates', ['updates' => $message['updates']]) ?>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?php if ($maintenance !== []): ?>
    <section class="status__part" aria-labelledby="maintenance-title">
        <h2 id="maintenance-title"><?= e(t('status.maintenance')) ?></h2>
        <ul class="box">
            <?php foreach ($maintenance as $date): ?>
            <?php $isRunning = $date['start'] <= $now; ?>
            <li class="incident<?php if ($isRunning): ?> is-maintenance<?php endif; ?>">
                <h3><?= e(implode(', ', $date['names'])) ?></h3>
                <p class="small muted"><?= e(t($isRunning ? 'status.maintenance_running' : 'status.maintenance_planned', ['start' => formatTime($date['start']), 'end' => formatTimeFrom($date['start'], $date['end'])])) ?></p>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <section class="status__part" aria-labelledby="services-title">
        <h2 id="services-title"><?= e(t('status.services')) ?></h2>
        <?php if ($monitors === []): ?>
        <p><?= e(t('status.no_services')) ?></p>
        <?php else: ?>
        <ul class="box">
            <?php foreach ($monitors as $monitor): ?>
            <?php
            $summary = match (true) {
                $monitor['uptime'] === null => t('status.days_none', $days),
                $monitor['troubled'] === 0 => t('status.days_ok', $days),
                default => t('status.days_troubled', [...$days, 'count' => $monitor['troubled']]),
            };
            $tone = ['up' => 'up', 'down' => 'down', 'maintenance' => 'maintenance'][$monitor['state']] ?? 'none';
            ?>
            <li class="service">
                <h3 class="service__name"><?= e($monitor['name']) ?></h3>
                <span class="state is-<?= e($tone) ?>"><?= $view->partial('icons/' . ($icons[$monitor['state']] ?? 'pending')) ?><?= e(t("status.state.{$monitor['state']}")) ?></span>
                <div class="days" role="img" aria-label="<?= e($summary) ?>"><?php foreach ($monitor['days'] as $day): ?><i<?php if ($day['state'] !== 'up'): ?> class="is-<?= e($day['state']) ?>"<?php endif; ?><?php if (in_array($day['state'], ['partial', 'down'], true)): ?> title="<?= e(t('status.day', ['date' => gmdate(t('format.date'), $day['start']), 'percent' => $percent($day['uptime'])])) ?>"<?php endif; ?>></i><?php endforeach; ?></div>
                <p class="service__scale small muted"><span><?= e(t('status.days_ago', ['days' => StatusReport::DAYS - 1])) ?></span><span><?= e($monitor['uptime'] === null ? t('status.uptime_none') : t('status.uptime', ['percent' => $percent($monitor['uptime'])])) ?></span><span><?= e(t('status.today')) ?></span></p>
            </li>
            <?php endforeach; ?>
        </ul>
        <p class="status__legend small muted" aria-hidden="true"><?php foreach (['up', 'partial', 'down', 'none'] as $state): ?><span><span class="days"><i class="is-<?= e($state) ?>"></i></span><?= e(t("status.legend.$state")) ?></span><?php endforeach; ?></p>
        <?php endif; ?>
    </section>

    <?php if ($resolved !== []): ?>
    <section class="status__part" aria-labelledby="resolved-title">
        <h2 id="resolved-title"><?= e(t('status.messages_resolved', ['days' => StatusReport::INCIDENT_DAYS])) ?></h2>
        <?php foreach ($resolved as $message): ?>
        <article class="box message">
            <h3><?= e($message['title']) ?></h3>
            <?= $view->partial('status-updates', ['updates' => $message['updates']]) ?>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <section class="status__part" aria-labelledby="incidents-title">
        <h2 id="incidents-title"><?= e(t('status.incidents', ['days' => StatusReport::INCIDENT_DAYS])) ?></h2>
        <?php if ($incidents === []): ?>
        <p><?= e(t('status.no_incidents')) ?></p>
        <?php else: ?>
        <ul class="box">
            <?php foreach ($incidents as $incident): ?>
            <?php $duration = formatDuration($incident['duration_seconds']); ?>
            <li class="incident<?php if ($incident['ended_at'] === null): ?> is-open<?php endif; ?>">
                <h3><?= e($incident['name']) ?></h3>
                <p class="small muted"><?= e($incident['ended_at'] === null
                    ? t('status.incident_open', ['start' => formatTime($incident['started_at']), 'duration' => $duration])
                    : t('status.incident_ended', ['start' => formatTime($incident['started_at']), 'end' => formatTime($incident['ended_at']), 'duration' => $duration])) ?></p>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>

    <footer class="small muted"><?= e(t('status.as_of', ['time' => formatTime($now), 'timezone' => Config::get('timezone')])) ?></footer>
</main>
