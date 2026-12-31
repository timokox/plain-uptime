<?php

declare(strict_types=1);

$title = t("$textKey.title");
?>
<article class="gate">
    <h1><?= e($title) ?></h1>
    <p><?= e(t("$textKey.text")) ?></p>
    <p class="small muted"><?= e(t('error.code_label')) ?> <?= e($status) ?></p>
    <p><a class="button" href="<?= e(url('/')) ?>"><?= e(t('error.back_home')) ?></a></p>
</article>
