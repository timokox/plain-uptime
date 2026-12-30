<?php

declare(strict_types=1);

$title = t('templates.title');
$address = "/channels/{$channel['id']}";
$error = static fn (string $field): ?string => isset($errors[$field]) ? t($errors[$field]) : null;
$firstError = array_key_first($errors);
$placeholderFacts = array_combine(
    array_map(static fn (string $name): string => ":$name", $placeholders),
    array_map(static fn (string $name): string => t("templates.placeholder.$name"), $placeholders),
);
?>
<div class="page">
    <header class="page__intro">
        <p><a href="<?= e(url($address)) ?>"><?= e($channel['name']) ?></a></p>
        <h1><?= e($title) ?></h1>
        <p class="page__hint"><?= e(t('templates.intro')) ?></p>
        <?php if ($errors !== []): ?>
        <p class="alert" role="alert"><?= $view->partial('icons/error') ?><span><?= e(t('templates.invalid')) ?></span></p>
        <?php endif; ?>
    </header>

    <section class="page__section" aria-labelledby="placeholders-title">
        <h2 id="placeholders-title"><?= e(t('templates.placeholders')) ?></h2>
        <?= $view->partial('facts', ['facts' => $placeholderFacts]) ?>
    </section>

    <form class="form" method="post" action="<?= e(url("$address/templates")) ?>" novalidate>
        <?= $view->partial('csrf') ?>
        <?php foreach ($defaults as $name => $default): ?>
        <fieldset class="fieldset">
            <legend class="fieldset__title"><?= e(t("notify.$name.name")) ?></legend>
            <?= $view->partial('field', [
                'name' => "{$name}_subject",
                'type' => 'text',
                'label' => t('templates.subject'),
                'value' => $templates[$name]['subject'] ?? '',
                'hint' => null,
                'error' => $error("{$name}_subject"),
                'autocomplete' => 'off',
                'isFocused' => $firstError === "{$name}_subject",
                'isRequired' => false,
            ]) ?>
            <?= $view->partial('textarea', [
                'name' => "{$name}_body",
                'label' => t('templates.body'),
                'value' => $templates[$name]['body'] ?? '',
                'rows' => 7,
                'error' => $error("{$name}_body"),
                'isFocused' => $firstError === "{$name}_body",
            ]) ?>
            <details>
                <summary><?= e(t('templates.default')) ?></summary>
                <pre class="code"><?= e("{$default['subject']}\n\n{$default['body']}") ?></pre>
            </details>
        </fieldset>
        <?php endforeach; ?>
        <div class="actions">
            <button class="button" type="submit"><?= e(t('monitors.save')) ?></button>
            <a class="button is-secondary" href="<?= e(url($address)) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>
</div>
