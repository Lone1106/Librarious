<?php
/**
 * Genres: list with icon/colour preview, books, start page selection; editing on genre_edit.
 *
 * @var list<array>    $genres   with their number of books
 * @var array          $errors   featured => message
 * @var list<int>|null $checked  genres checked for the start page after a failed save (null = as stored)
 * @var int            $max      at most this many genres on the start page
 */
?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<div class="toolbar">
    <p class="muted intro"><?= esc(t('Books get their genre from this list. Members browse the catalogue by genre on their start page – choose up to {max} genres for it.', ['max' => $max])) ?></p>
    <div class="actions">
        <a class="btn btn-primary" href="<?= esc(url('genre_edit')) ?>"><span aria-hidden="true">+</span> <?= esc(t('New genre')) ?></a>
    </div>
</div>

<?php if (isset($errors['featured'])): ?><div class="alert alert-error" role="alert" id="featured-error"><?= esc($errors['featured']) ?></div><?php endif; ?>
<div class="card card-flush">
    <?php if (! $genres): ?>
        <p class="muted pad"><?= esc(t('No genres yet.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="genres-caption" tabindex="0">
            <table class="table">
                <caption id="genres-caption" class="visually-hidden"><?= esc(t('Genres')) ?></caption>
                <thead><tr>
                    <th scope="col"><?= esc(t('Name')) ?></th>
                    <th scope="col" class="right"><?= esc(t('Books')) ?></th>
                    <th scope="col" class="center"><?= esc(t('On start page')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= esc(t('Actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($genres as $g): $id = (int) $g['id']; $on = $checked !== null ? in_array($id, $checked, true) : (bool) $g['featured']; ?>
                    <tr>
                        <td>
                            <span class="genre-name">
                                <span class="genre-chip"<?= genre_tint_style((string) $g['color']) ?> aria-hidden="true"><?= icon('genre-' . $g['icon']) ?></span>
                                <a href="<?= esc(url('genre_edit', ['id' => $id])) ?>"><?= esc($g['name']) ?></a>
                            </span>
                        </td>
                        <td class="right">
                            <?php if ($g['books']): ?>
                                <a href="<?= esc(url('books', ['genre' => $g['name']])) ?>"><?= (int) $g['books'] ?></a>
                            <?php else: ?>
                                <span class="muted">0</span>
                            <?php endif; ?>
                        </td>
                        <td class="center">
                            <input type="checkbox" name="featured[]" value="<?= $id ?>" form="genres-featured"<?= $on ? ' checked' : '' ?>
                                   aria-label="<?= esc(t('On start page') . ': ' . $g['name']) ?>"<?= isset($errors['featured']) ? ' aria-describedby="featured-error"' : '' ?>>
                        </td>
                        <td class="right nowrap">
                            <a class="btn btn-sm" href="<?= esc(url('genre_edit', ['id' => $id])) ?>"><?= esc(t('Edit')) ?><span class="visually-hidden">: <?= esc($g['name']) ?></span></a>
                            <form method="post" data-confirm="<?= esc($g['books']
                                ? t('Delete "{name}"? {count} book(s) will have no genre afterwards.', ['name' => $g['name'], 'count' => (int) $g['books']])
                                : t('Delete "{name}"?', ['name' => $g['name']])) ?>" data-confirm-button="<?= esc(t('Delete')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <button type="submit" class="btn btn-sm btn-danger"><?= esc(t('Delete')) ?><span class="visually-hidden">: <?= esc($g['name']) ?></span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php // The checkboxes above belong to this form (form="genres-featured") – each row has its own delete form ?>
        <form method="post" id="genres-featured" class="form-actions pad">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="featured">
            <button type="submit" class="btn btn-secondary"><?= esc(t('Save start page genres')) ?></button>
            <span class="muted small form-actions-hint"><?= esc(t('At most {max}.', ['max' => $max])) ?></span>
        </form>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
