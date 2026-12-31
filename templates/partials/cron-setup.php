<?php

declare(strict_types=1);

// Expects $cronCommand and $cronUrl.
?>
<h3><?= e(t('cron.command')) ?></h3>
<pre class="code"><code><?= e($cronCommand) ?></code></pre>
<p class="small muted"><?= e(t('cron.command_hint')) ?></p>

<h3><?= e(t('cron.url')) ?></h3>
<pre class="code"><code><?= e($cronUrl) ?></code></pre>
<p class="small muted"><?= e(t('cron.url_hint')) ?></p>
