<?php

declare(strict_types=1);

$title = $page['title'];
?>
<?= $view->partial('status-header') ?>
<main class="status">
    <form class="box box__body form status__gate" method="post" action="<?= e(url("/status/{$page['slug']}")) ?>">
        <p><?= e(t('status.password.text')) ?></p>
        <?= $view->partial('field', [
            'name' => 'password',
            'type' => 'password',
            'label' => t('login.password'),
            'value' => '',
            'hint' => null,
            'error' => $error,
            'autocomplete' => 'current-password',
            'isFocused' => true,
        ]) ?>
        <button class="button" type="submit"><?= e(t('status.password.submit')) ?></button>
    </form>
</main>
