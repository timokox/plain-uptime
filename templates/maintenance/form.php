<?php

declare(strict_types=1);

$isNew = $window === null;
$title = $isNew ? t('maintenance.create') : $window['name'];
$action = $isNew ? '/maintenance' : "/maintenance/{$window['id']}";
$firstError = array_key_first($errors);
$field = static fn (string $name, string $type, array $more = []): string => $view->partial('field', [
    'name' => $name,
    'type' => $type,
    'label' => t("maintenance.field.$name"),
    'value' => $input[$name],
    'hint' => null,
    'error' => isset($errors[$name]) ? t($errors[$name]) : null,
    'autocomplete' => 'off',
    'isFocused' => $firstError === $name,
    ...$more,
]);
$list = static fn (string $name, array $options, array $checked, ?string $hint): string => $view->partial('checkbox-list', [
    'name' => $name,
    'options' => $options,
    'checked' => $checked,
    'label' => t("maintenance.field.$name"),
    'hint' => $hint,
    'error' => isset($errors[$name]) ? t($errors[$name]) : null,
]);
$select = static fn (string $name, string $label, array $options): string => $view->partial('select', [
    'name' => $name,
    'label' => $label,
    'value' => $input[$name],
    'options' => $options,
    'error' => isset($errors[$name]) ? t($errors[$name]) : null,
    'isFocused' => $firstError === $name,
]);
$repetitionTexts = array_map(static fn (string $repetition): string => t("maintenance.repetition.$repetition"), $repetitions);
$weekdayTexts = array_map(static fn (int $day): string => t("maintenance.weekday.$day"), array_combine(range(1, 7), range(1, 7)));
?>
<div class="settings">
<?= $view->partial('settings-nav') ?>
<div class="stack">
    <header class="gate__intro">
        <p><a href="<?= e(url('/maintenance')) ?>"><?= e(t('maintenance.back')) ?></a></p>
        <h1><?= e($title) ?></h1>
        <p class="muted"><?= e(t('maintenance.not_backwards')) ?></p>
        <?php if ($errors !== []): ?>
        <?= $view->partial('alert', ['kind' => 'error', 'text' => t('maintenance.invalid')]) ?>
        <?php endif; ?>
        <?php foreach ($emptyGroups as $group): ?>
        <?= $view->partial('alert', ['kind' => 'warning', 'text' => t('maintenance.empty_group', ['group' => $group])]) ?>
        <?php endforeach; ?>
    </header>

    <form class="box box__body form" method="post" action="<?= e(url($action)) ?>" data-module="repetition" novalidate>
        <?= $view->partial('csrf') ?>
        <?= $field('name', 'text', ['hint' => t('maintenance.field.name_hint')]) ?>
        <?= $select('repetition', t('maintenance.field.repetition'), array_combine($repetitions, $repetitionTexts)) ?>

        <fieldset class="fieldset" data-repetition="once">
            <legend class="fieldset__title"><?= e(t('maintenance.single')) ?></legend>
            <?= $field('starts_at', 'datetime-local') ?>
            <?= $field('ends_at', 'datetime-local') ?>
        </fieldset>

        <fieldset class="fieldset" data-repetition="daily weekly monthly">
            <legend class="fieldset__title"><?= e(t('maintenance.repeated')) ?></legend>
            <?= $field('start_time', 'time') ?>
            <?= $field('duration_minutes', 'number', ['hint' => t('maintenance.field.duration_hint'), 'min' => 1, 'max' => $maxDuration]) ?>
        </fieldset>
        <div data-repetition="weekly">
            <?= $list('weekdays', $weekdayTexts, $input['weekdays'], t('maintenance.field.weekdays_hint')) ?>
        </div>
        <div data-repetition="monthly">
            <?= $field('month_day', 'number', ['hint' => t('maintenance.field.month_day_hint'), 'min' => 1, 'max' => 31]) ?>
        </div>

        <?= $select('timezone', t('profile.timezone'), array_combine($timezones, $timezones)) ?>
        <?php if ($groups !== []): ?>
        <?= $list('groups', array_combine($groups, $groups), array_keys(array_flip($input['groups'])), t('maintenance.field.groups_hint')) ?>
        <?php endif; ?>
        <?= $list('monitors', $monitors, $input['monitors'], null) ?>

        <div class="field">
            <label class="checkbox">
                <input type="checkbox" name="is_announced" value="1"<?php if ($input['is_announced'] === 1): ?> checked<?php endif; ?> aria-describedby="is_announced-hint">
                <span><?= e(t('maintenance.field.is_announced')) ?></span>
            </label>
            <p class="field__hint" id="is_announced-hint"><?= e(t('maintenance.field.is_announced_hint', ['days' => $announcedDays])) ?></p>
        </div>

        <div class="actions">
            <button class="button" type="submit"><?= e(t($isNew ? 'maintenance.create' : 'monitors.save')) ?></button>
            <a class="button is-secondary" href="<?= e(url('/maintenance')) ?>"><?= e(t('monitors.cancel')) ?></a>
        </div>
    </form>

    <?php if (!$isNew): ?>
    <section class="box entry" aria-labelledby="delete-title">
        <div class="entry__text">
            <h2 id="delete-title"><?= e(t('maintenance.delete_section')) ?></h2>
            <p class="small muted"><?= e(t('maintenance.delete_text')) ?></p>
        </div>
        <a class="button is-danger" href="<?= e(url("$action/delete")) ?>"><?= e(t('monitors.delete')) ?></a>
    </section>
    <?php endif; ?>
</div>
</div>
