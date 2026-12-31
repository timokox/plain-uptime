<?php

declare(strict_types=1);

// Expects $text and $kind: "error", "warning" or "up". $link (address => text) is optional.
$icon = ['up' => 'check', 'warning' => 'warning'][$kind] ?? 'error';
$role = ['up' => ' role="status"', 'error' => ' role="alert"'][$kind] ?? '';
?>
<p class="alert is-<?= e($kind) ?>"<?= $role ?>><?= $view->partial("icons/$icon") ?><span><?= e($text) ?><?php foreach ($link ?? [] as $address => $linkText): ?> <a href="<?= e($address) ?>"><?= e($linkText) ?></a><?php endforeach; ?></span></p>
