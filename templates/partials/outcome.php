<?php

declare(strict_types=1);

// Expects $isOk, the outcome of a single check. The state of a monitor has its own partial.
?>
<span class="state is-<?= $isOk ? 'up' : 'down' ?>"><?= $view->partial($isOk ? 'icons/check' : 'icons/error') ?><?= e(t($isOk ? 'check.ok' : 'check.failed')) ?></span>
