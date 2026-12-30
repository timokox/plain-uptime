<?php

declare(strict_types=1);

$title = t('channels.title');
?>
<div class="page">
    <header class="page__intro">
        <h1><?= e($title) ?></h1>
        <p class="page__hint"><?= e(t('channels.intro')) ?></p>
        <?php if ($notice !== null): ?>
        <p class="alert is-up" role="status"><?= $view->partial('icons/check') ?><span><?= e(t("channels.notice.$notice")) ?></span></p>
        <?php endif; ?>
        <?php if ($isMailMissing): ?>
        <p class="alert is-warning"><?= $view->partial('icons/warning') ?><span><?= e(t('channels.mail_missing')) ?></span></p>
        <?php endif; ?>
        <div class="actions">
            <?php foreach ($types as $type): ?>
            <a class="button" href="<?= e(url('/channels/new', ['type' => $type])) ?>"><?= e(t("channels.new.$type")) ?></a>
            <?php endforeach; ?>
            <a class="button is-secondary" href="<?= e(url('/mail')) ?>"><?= e(t('mail.title')) ?></a>
        </div>
    </header>

    <?php if ($channels === []): ?>
    <p class="page__hint"><?= e(t('channels.empty')) ?></p>
    <?php else: ?>
    <ul class="monitors">
        <?php foreach ($channels as $channel): ?>
        <li class="monitors__item">
            <a class="monitors__name" href="<?= e(url("/channels/{$channel['id']}")) ?>"><?= e($channel['name']) ?></a>
            <?php if ($channel['is_enabled'] === 0): ?>
            <span class="state is-paused"><?= $view->partial('icons/pause') ?><?= e(t('channels.state.off')) ?></span>
            <?php elseif ($channel['error'] !== null || $channel['destination'] === null): ?>
            <span class="state is-down"><?= $view->partial('icons/error') ?><?= e(t('channels.state.error')) ?></span>
            <?php elseif ($channel['last_success_at'] === null): ?>
            <span class="state is-pending"><?= $view->partial('icons/pending') ?><?= e(t('channels.state.unused')) ?></span>
            <?php else: ?>
            <span class="state is-up"><?= $view->partial('icons/check') ?><?= e(t('channels.state.ok')) ?></span>
            <?php endif; ?>
            <span class="monitors__target"><?= e(t("channels.type.{$channel['type']}")) ?><?php if ($channel['destination'] !== null): ?>: <?= e($channel['destination']) ?><?php endif; ?></span>
            <?php if ($channel['last_success_at'] !== null): ?>
            <span class="monitors__interval"><?= e(t('channels.last_success', ['time' => formatTime($channel['last_success_at'])])) ?></span>
            <?php endif; ?>
            <?php if ($channel['error'] !== null): ?>
            <span class="monitors__last"><?= e(t("notify.error.{$channel['error']}")) ?></span>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
