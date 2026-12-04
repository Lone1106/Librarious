<?php
/**
 * New genre, or name, icon and colour of one (the icon and colour are its tile on the members' start page).
 *
 * @var array|null $genre   the genre being edited (null = new)
 * @var array      $data    name, icon, color (#rrggbb)
 * @var array      $errors
 * @var array      $icons   key => English name (App\Libraries\GenreStyle::ICONS)
 */
?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<form method="post" class="card card-form genre-style"<?= genre_tint_style((string) $data['color']) ?> data-genre-style action="<?= esc($genre ? url('genre_edit', ['id' => $genre['id']]) : url('genre_edit')) ?>">
    <?= csrf_field() ?>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= esc(t('Please correct the highlighted fields.')) ?></div><?php endif; ?>

    <?= form_section_start(t('Genre'), $genre ? t('Renaming moves its books along.') : '') ?>
        <?= form_field('name', ['label' => t('Name'), 'type' => 'text', 'required' => true, 'span' => 12,
            'placeholder' => t('e.g. Crime, Children\'s book, Non-fiction')], $data['name'], $errors['name'] ?? null) ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Start page tile'), t('Icon and colour of the genre\'s tile on the members\' start page.')) ?>
        <?php // Icon: a dropdown (details) with the icon grid – radio buttons, so it works without script; forms.js shows the choice in the button and closes it ?>
        <fieldset class="field span-6<?= isset($errors['icon']) ? ' has-error' : '' ?>"<?= isset($errors['icon']) ? ' aria-describedby="icon-error"' : '' ?>>
            <legend><?= esc(t('Icon')) ?></legend>
            <details class="icon-picker" data-icon-picker>
                <summary class="icon-picker-current">
                    <?php $current = isset($icons[$data['icon']]) ? $data['icon'] : 'other'; ?>
                    <span class="icon-picker-value" data-icon-current><?= icon('genre-' . $current) ?><span><?= esc(t($icons[$current])) ?></span></span>
                    <span class="visually-hidden"><?= esc(t('Choose icon')) ?></span>
                </summary>
                <div class="icon-picker-panel">
                    <div class="icon-choices">
                        <?php foreach ($icons as $key => $label): ?>
                            <label class="icon-choice">
                                <input type="radio" name="icon" value="<?= esc($key) ?>"<?= $data['icon'] === $key ? ' checked' : '' ?> required>
                                <span class="icon-choice-box"><?= icon('genre-' . $key) ?><span class="icon-choice-name"><?= esc(t($label)) ?></span></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </details>
            <?php if (isset($errors['icon'])): ?><div class="error" id="icon-error"><?= esc($errors['icon']) ?></div><?php endif; ?>
        </fieldset>
        <?= form_field('color', ['label' => t('Colour'), 'type' => 'color', 'span' => 6, 'required' => true,
            'help' => t('Any colour – very light or dark colours are adjusted so the tile stays readable.')], $data['color'], $errors['color'] ?? null) ?>
    <?= form_section_end() ?>

    <div class="form-actions bar">
        <button type="submit" class="btn btn-primary"><?= esc(t('Save')) ?></button>
        <a href="<?= esc(url('genres')) ?>" class="btn btn-ghost"><?= esc(t('Cancel')) ?></a>
    </div>
</form>
<?= $this->endSection() ?>
