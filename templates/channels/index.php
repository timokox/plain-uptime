<?php

declare(strict_types=1);

$title = t('channels.title');
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <h1><?= e($title) ?></h1>
        <p class="muted"><?= e(t('channels.intro')) ?></p>
        <?php if ($notice !== null): ?>
        <?= $view->partial('alert', ['kind' => 'up', 'text' => t("channels.notice.$notice")]) ?>
        <?php endif; ?>
        <?php if ($isMailMissing): ?>
        <?= $view->partial('alert', ['kind' => 'warning', 'text' => t('channels.mail_missing'), 'link' => [url('/mail') => t('mail.title')]]) ?>
        <?php endif; ?>
    </header>

    <section class="box" aria-labelledby="channels-title">
        <h2 class="visually-hidden" id="channels-title"><?= e($title) ?></h2>
        <?php if ($channels === []): ?>
        <p class="box__body"><?= e(t('channels.empty')) ?></p>
        <?php endif; ?>
        <?php foreach ($channels as $channel): ?>
        <?php $hasFailed = $channel['error'] !== null || $channel['destination'] === null; ?>
        <div class="entry">
            <div class="entry__text">
                <a href="<?= e(url("/channels/{$channel['id']}")) ?>"><b><?= e($channel['name']) ?></b></a>
                <span class="small muted"><?= e(t("channels.type.{$channel['type']}")) ?><?php if ($channel['destination'] !== null): ?>: <?= e($channel['destination']) ?><?php endif; ?></span>
                <?php if ($channel['error'] !== null): ?>
                <span class="small"><?= e(t("notify.error.{$channel['error']}")) ?></span>
                <?php elseif ($channel['last_success_at'] !== null): ?>
                <span class="small muted"><?= e(t('channels.last_success', ['time' => formatTime($channel['last_success_at'])])) ?></span>
                <?php endif; ?>
            </div>
            <?php if ($channel['is_enabled'] === 0): ?>
            <span class="state is-paused"><?= $view->partial('icons/pause') ?><?= e(t('channels.state.off')) ?></span>
            <?php elseif ($hasFailed): ?>
            <span class="state is-down"><?= $view->partial('icons/error') ?><?= e(t('channels.state.error')) ?></span>
            <?php elseif ($channel['last_success_at'] === null): ?>
            <span class="state is-pending"><?= $view->partial('icons/pending') ?><?= e(t('channels.state.unused')) ?></span>
            <?php else: ?>
            <span class="state is-up"><?= $view->partial('icons/check') ?><?= e(t('channels.state.ok')) ?></span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </section>

    <section class="box" aria-labelledby="new-title">
        <div class="box__head"><h2 id="new-title"><?= e(t('channels.add')) ?></h2></div>
        <div class="box__body">
            <div class="actions">
                <?php foreach ($types as $type): ?>
                <a class="button is-secondary" href="<?= e(url('/channels/new', ['type' => $type])) ?>" aria-label="<?= e(t("channels.new.$type")) ?>"><?= e(t("channels.type.$type")) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>
</div>
