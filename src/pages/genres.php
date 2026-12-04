<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Genres: the list books pick their genre from (book form) – members browse by it on their start page.
// Administrators only (see page_allowed()). Renaming moves the books along, deleting leaves them without a genre.

$errors = [];
$newName = '';

if (is_post()) {
    $action = post('action');

    if ($action === 'add') {
        [$newName, $error] = validate_genre_name(post('name'));
        if ($error) {
            $errors['add'] = $error;
        } else {
            $id = add_genre($newName);
            audit('genre.created', 'genre', $id, $newName);
            flash('success', t('Genre "{name}" added.', ['name' => $newName]));
            redirect('genres');
        }
    }

    $genre = find_genre((int)post('id'));
    if ($genre && $action === 'rename') {
        [$name, $error] = validate_genre_name(post('name'), (int)$genre['id']);
        if ($error) {
            $errors['rename_' . $genre['id']] = $error;
        } else {
            if ($name !== $genre['name']) {
                rename_genre($genre, $name);
                audit('genre.renamed', 'genre', (int)$genre['id'], $name, ['name' => [$genre['name'], $name]]);
                flash('success', t('Genre renamed to "{name}".', ['name' => $name]));
            }
            redirect('genres');
        }
    }
    if ($genre && $action === 'delete') {
        delete_genre($genre);
        audit('genre.deleted', 'genre', (int)$genre['id'], $genre['name'], ['books' => (string)$genre['books']]);
        flash('success', t('Genre "{name}" deleted.', ['name' => $genre['name']]));
        redirect('genres');
    }
    if (!$errors) {
        redirect('genres');
    }
}

$genres = db()->query('SELECT g.*, (SELECT COUNT(*) FROM titles t WHERE t.genre = g.name) AS books
    FROM genres g ORDER BY g.name COLLATE ALPHA')->fetchAll();

layout_header(t('Genres'), 'genres');
?>
<p class="muted intro"><?= e(t('Books get their genre from this list. Members browse the catalogue by genre on their start page – the genres with the most books are shown there.')) ?></p>

<form method="post" class="card card-form mt genre-add">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <?php form_field('name', ['label' => t('New genre'), 'type' => 'text', 'required' => true, 'span' => 12,
        'placeholder' => t('e.g. Crime, Children\'s book, Non-fiction')], $newName, $errors['add'] ?? null); ?>
    <button type="submit" class="btn btn-primary"><span aria-hidden="true">+</span> <?= e(t('Add')) ?></button>
</form>

<div class="card card-flush">
    <?php if (!$genres): ?>
        <p class="muted pad"><?= e(t('No genres yet.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="genres-caption" tabindex="0">
            <table class="table">
                <caption id="genres-caption" class="visually-hidden"><?= e(t('Genres')) ?></caption>
                <thead><tr>
                    <th scope="col"><?= e(t('Name')) ?></th>
                    <th scope="col" class="right"><?= e(t('Books')) ?></th>
                    <th scope="col"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($genres as $g): $id = (int)$g['id']; $error = $errors['rename_' . $id] ?? null; ?>
                    <tr>
                        <td>
                            <form method="post" class="genre-rename">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="rename">
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <label for="genre-<?= $id ?>" class="visually-hidden"><?= e(t('Name')) ?>: <?= e($g['name']) ?></label>
                                <input type="text" id="genre-<?= $id ?>" name="name" maxlength="60" required
                                       value="<?= e($error ? post('name') : $g['name']) ?>"<?= $error ? ' aria-invalid="true" aria-describedby="genre-' . $id . '-error"' : '' ?>>
                                <button type="submit" class="btn btn-sm"><?= e(t('Rename')) ?><span class="visually-hidden">: <?= e($g['name']) ?></span></button>
                            </form>
                            <?php if ($error): ?><div class="error" id="genre-<?= $id ?>-error"><?= e($error) ?></div><?php endif; ?>
                        </td>
                        <td class="right">
                            <?php if ($g['books']): ?>
                                <a href="<?= e(url('books', ['genre' => $g['name']])) ?>"><?= (int)$g['books'] ?></a>
                            <?php else: ?>
                                <span class="muted">0</span>
                            <?php endif; ?>
                        </td>
                        <td class="right nowrap">
                            <form method="post" data-confirm="<?= e($g['books']
                                ? t('Delete "{name}"? {count} book(s) will have no genre afterwards.', ['name' => $g['name'], 'count' => (int)$g['books']])
                                : t('Delete "{name}"?', ['name' => $g['name']])) ?>" data-confirm-button="<?= e(t('Delete')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <button type="submit" class="btn btn-sm btn-danger"><?= e(t('Delete')) ?><span class="visually-hidden">: <?= e($g['name']) ?></span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php layout_footer();
