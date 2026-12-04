<?php
/**
 * Add a book (step 'isbn': look up by ISBN or search by title; step 'form': check the data and save) or edit one.
 *
 * @var array|null      $book            the title being edited (null = new)
 * @var int             $id
 * @var array           $fields          TitleModel::fields() with the genre options
 * @var array           $data            form values
 * @var array           $errors
 * @var string          $step            'isbn' or 'form'
 * @var array|null      $lookupNotice    [type, message]
 * @var string          $isbnInput
 * @var bool            $hasRemoteCover
 * @var string          $copies
 * @var string          $searchTitle
 * @var string          $searchAuthor
 * @var list<array>|null $results        title search results or editions (null = no search yet), with existing_id
 * @var bool            $useDnb
 * @var bool            $useOl
 * @var bool            $online
 * @var string          $workId
 * @var string          $source          'dnb' or 'ol'
 */

use App\Libraries\BookData;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<?php if ($step === 'isbn'): ?>
    <form method="get" action="<?= esc(page_url('book_edit')) ?>" class="card card-form">
        <?= form_section_start(t('Look up by ISBN'), $online
            ? t('Type or scan the ISBN – title, author, publisher and cover are fetched online (sources: {sources}).', ['sources' => BookData::sourcesLabel()])
            : t('Type or scan the ISBN – the catalogue is checked for it. Looking up book data online is switched off in the settings.')) ?>
            <?= form_field('isbn', ['label' => t('ISBN'), 'type' => 'text', 'required' => true, 'span' => 12,
                'help' => t('ISBN-10 or ISBN-13, with or without hyphens. A barcode scanner works too.')], $isbnInput, $errors['lookup_isbn'] ?? null) ?>
        <?= form_section_end() ?>
        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> <?= esc(t('Look up')) ?></button>
            <a class="btn" href="<?= esc(url('book_edit', ['manual' => 1])) ?>"><?= esc(t('Enter manually')) ?></a>
            <a class="btn btn-ghost" href="<?= esc(url('books')) ?>"><?= esc(t('Cancel')) ?></a>
        </div>
    </form>

    <?php if ($online): ?>
    <form method="get" action="<?= esc(page_url('book_edit')) ?>" class="card card-form mt">
        <input type="hidden" name="search" value="1">
        <?= form_section_start(t('Search by title'), t('For books without an ISBN at hand. Pick the matching edition from the results.')) ?>
            <?= form_field('search_title', ['label' => t('Title'), 'type' => 'text', 'required' => true, 'span' => 6], $searchTitle, $errors['search_title'] ?? null) ?>
            <?= form_field('search_author', ['label' => t('Author'), 'type' => 'text', 'span' => 6], $searchAuthor) ?>
        <?= form_section_end() ?>
        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> <?= esc(t('Look up')) ?></button>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($results !== null): ?>
        <section class="card mt" aria-labelledby="results-title">
            <h2 id="results-title"><?= esc($workId !== '' ? t('Editions on Open Library') : ($source === 'ol' ? t('Results on Open Library') : t('Results in the German National Library'))) ?></h2>
            <?php if (! $results): ?>
                <p class="muted"><?= esc(t('Nothing found. Try a shorter title, or enter the book manually.')) ?></p>
            <?php endif; ?>
            <?php if ($workId === '' && $useDnb && $useOl): ?>
                <p class="small"><a href="<?= esc(url('book_edit', ['search' => 1, 'search_title' => $searchTitle, 'search_author' => $searchAuthor] + ($source === 'ol' ? [] : ['source' => 'ol']))) ?>">
                    <?= esc($source === 'ol' ? t('Search the German National Library instead') : t('Not the right book? Search Open Library instead (better for books from abroad)')) ?></a></p>
            <?php endif; ?>
            <?php if ($results): ?>
                <div class="table-scroll" role="region" aria-labelledby="results-title" tabindex="0">
                <table class="table">
                    <thead><tr><th><?= esc(t('Title')) ?></th><th><?= esc(t('Edition')) ?></th><th><?= esc(t('ISBN')) ?></th><th class="right"><span class="visually-hidden"><?= esc(t('Actions')) ?></span></th></tr></thead>
                    <tbody>
                    <?php foreach ($results as $r): ?>
                        <tr>
                            <td><strong><?= esc(title_label($r)) ?></strong><?php if ($r['authors']): ?><br><span class="muted small"><?= esc($r['authors']) ?></span><?php endif; ?></td>
                            <td class="small"><?= esc(implode(' · ', array_filter([$r['publisher'], $r['published'], $r['language']]))) ?></td>
                            <td class="small nowrap"><?= esc($r['isbn'] ?: '–') ?></td>
                            <td class="right nowrap">
                                <?php if ($r['existing_id']): ?>
                                    <a class="btn btn-sm" href="<?= esc(title_url($r['existing_id'])) ?>"><?= esc(t('In catalogue')) ?></a>
                                <?php elseif ($r['isbn'] !== ''): ?>
                                    <a class="btn btn-sm btn-primary" href="<?= esc(url('book_edit', ['isbn' => $r['isbn']])) ?>"><?= esc(t('Select')) ?></a>
                                <?php else: ?>
                                    <a class="btn btn-sm" href="<?= esc(url('book_edit', ['manual' => 1] + array_diff_key($r, ['isbn' => 1, 'work' => 1]))) ?>"><?= esc(t('Select')) ?></a>
                                <?php endif; ?>
                                <?php if ($workId === '' && $r['work'] !== ''): ?>
                                    <a class="btn btn-sm btn-ghost" href="<?= esc(url('book_edit', ['work' => $r['work'], 'authors' => $r['authors']])) ?>"><?= esc(t('All editions')) ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php else: ?>

<form method="post" class="card card-form"<?= $book ? ' action="' . esc(url('book_edit', ['id' => $id])) . '"' : ' action="' . esc(url('book_edit')) . '"' ?>>
    <?= csrf_field() ?>
    <?php if ($lookupNotice): ?><div class="alert alert-<?= esc($lookupNotice[0]) ?>" role="status"><?= esc($lookupNotice[1]) ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= esc(t('Please correct the highlighted fields.')) ?></div><?php endif; ?>

    <?= form_section_start(t('Book')) ?>
        <?php foreach (['isbn', 'title', 'subtitle', 'authors', 'genre'] as $key): ?>
            <?= form_field($key, $fields[$key], $data[$key] ?? '', $errors[$key] ?? null) ?>
        <?php endforeach; ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Details'), t('Optional.')) ?>
        <?php foreach (['publisher', 'published', 'pages', 'language', 'description'] as $key): ?>
            <?= form_field($key, $fields[$key], $data[$key] ?? '', $errors[$key] ?? null) ?>
        <?php endforeach; ?>
    <?= form_section_end() ?>

    <?= form_section_start(t('Cover'), $online
        ? t('Loaded online (sources: {sources}) and stored on this server.', ['sources' => BookData::sourcesLabel()])
        : t('Loading covers online is switched off in the settings.')) ?>
        <div class="field span-12 cover-field">
            <?php if ($book): ?><?= book_cover($book) ?><?php endif; ?>
            <div>
                <?php if ($online): ?>
                <label class="checkbox"><input type="checkbox" name="fetch_cover" value="1"<?= $hasRemoteCover ? ' checked' : '' ?>>
                    <?= esc($book && $book['cover'] ? t('Replace with the cover found online') : t('Load the cover')) ?></label>
                <?php endif; ?>
                <?php if ($book && $book['cover']): ?>
                    <label class="checkbox"><input type="checkbox" name="remove_cover" value="1"> <?= esc(t('Remove cover')) ?></label>
                <?php endif; ?>
                <?php if ($online): ?><div class="help"><?= esc(t('Needs an ISBN.')) ?></div><?php endif; ?>
            </div>
        </div>
    <?= form_section_end() ?>

    <?php if (! $book): ?>
        <?= form_section_start(t('Copies'), t('Each copy gets its own inventory number.')) ?>
            <?= form_field('copies', ['label' => t('Number of copies'), 'type' => 'number', 'required' => true, 'span' => 4], $copies, $errors['copies'] ?? null) ?>
        <?= form_section_end() ?>
    <?php endif; ?>

    <div class="form-actions bar">
        <button type="submit" class="btn btn-primary"><?= esc(t('Save')) ?></button>
        <?php if (! $book): ?>
            <button type="submit" name="next" value="new" class="btn"><?= esc(t('Save & add another')) ?></button>
        <?php endif; ?>
        <a href="<?= esc($book ? title_url($id) : url('books')) ?>" class="btn btn-ghost"><?= esc(t('Cancel')) ?></a>
    </div>
</form>
<?php endif; ?>
<?= $this->endSection() ?>
