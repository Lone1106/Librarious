<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Add a book (step 1: ISBN lookup or title search in the German National Library / Open Library, step 2: check the
// data and save) or edit an existing one. Only the services switched on under Settings are used (BOOK_SOURCES).
// Administrators only (see page_allowed()).

$title = requested_title();
$id = $title ? (int)$title['id'] : 0;
if (!$title && (query('id') !== '' || query('slug') !== '')) {
    flash('error', t('Book not found.'));
    redirect('books');
}
if ($title && !is_post() && query('slug') === '' && pretty_urls() && $title['slug']) {
    redirect('book_edit', ['id' => $id]);
}

$fields = title_fields();
$genres = genre_list();
$fields['genre']['options'] = ['' => t('– no genre –')] + array_combine($genres, $genres);
if (!$genres) {
    $fields['genre']['help'] = t('No genres yet – set them up under Settings → Genres.');
}
$data = $title ?? array_fill_keys(array_keys($fields), '');
$data = array_map(fn($v) => (string)$v, $data);
$errors = [];
$step = $title ? 'form' : 'isbn';
$lookupNotice = null;  // [type, message] shown above the form
$isbnInput = '';
$hasRemoteCover = false;
$copies = '1';
$searchTitle = mb_substr(query('search_title'), 0, 200);
$searchAuthor = mb_substr(query('search_author'), 0, 200);
$results = null;       // title search results or editions of a work (null = no search yet)
$useDnb = book_source_enabled('dnb');
$useOl = book_source_enabled('openlibrary');
$online = $useDnb || $useOl;
$workId = $useOl && preg_match('/^OL\d+W$/', query('work')) ? query('work') : '';
// Title search: German National Library (default) or Open Library
$source = $useOl && (query('source') === 'ol' || !$useDnb) ? 'ol' : 'dnb';

// Step 1 → 2: look up the ISBN
if (!$title && !is_post() && query('isbn') !== '') {
    $isbnInput = mb_substr(query('isbn'), 0, 30);
    $isbn = normalize_isbn($isbnInput);
    if ($isbn === null) {
        $errors['lookup_isbn'] = t('This is not a valid ISBN. Please check it, or enter the book manually.');
    } elseif ($existing = find_title_by_isbn($isbn)) {
        flash('info', t('This book is already in the catalogue. You can add another copy here.'));
        redirect('book', ['id' => $existing['id']]);
    } else {
        $step = 'form';
        $data['isbn'] = $isbn;
        // German National Library first, then Open Library for books the DNB doesn't know
        $sources = array_filter([
            'DNB'          => $useDnb ? ['dnb_lookup', t('Found in the German National Library. Please check the data and save.')] : null,
            'Open Library' => $useOl ? ['openlibrary_lookup', t('Found on Open Library. Please check the data and save.')] : null,
        ]);
        $found = null;
        $unreachable = 0;
        foreach ($sources as $name => [$lookup, $message]) {
            try {
                if ($found = $lookup($isbn)) {
                    $lookupNotice = ['success', $message];
                    break;
                }
            } catch (Throwable $ex) {
                log_error("$name lookup failed", $ex);
                $unreachable++;
            }
        }
        // The DNB has no descriptions (and no page count for announced books) – take them from Open Library if it
        // knows the book; nice to have, so failures are ignored
        if ($found && $name === 'DNB' && $useOl) {
            try {
                $ol = openlibrary_lookup($isbn) ?? [];
                foreach (['description', 'pages'] as $key) {
                    if ($found[$key] === '' && ($ol[$key] ?? '') !== '') {
                        $found[$key] = $ol[$key];
                    }
                }
            } catch (Throwable $ex) {
                log_error('Open Library lookup failed', $ex);
            }
        }
        if ($found) {
            $hasRemoteCover = $found['has_cover'];
            unset($found['has_cover']);
            $data = $found + $data;
        } elseif (!$sources) {
            $lookupNotice = ['info', t('Looking up book data online is switched off in the settings. Please enter the details manually.')];
        } else {
            $lookupNotice = $unreachable === count($sources)
                ? ['warning', t('The book data services could not be reached ({sources}). Please enter the details manually or try again later.', ['sources' => book_sources_label()])]
                : ['info', t('This ISBN was not found (searched: {sources}). Please enter the details manually.', ['sources' => book_sources_label()])];
        }
    }
} elseif (!$title && query('manual') === '1') {
    // Optionally prefilled from a title search result without ISBN
    $step = 'form';
    foreach (['title', 'subtitle', 'authors', 'publisher', 'published', 'language'] as $key) {
        $data[$key] = mb_substr(query($key), 0, 300);
    }
} elseif (!$title && $workId !== '') {
    try {
        $results = openlibrary_editions($workId, mb_substr(query('authors'), 0, 300));
    } catch (Throwable $ex) {
        log_error('Open Library editions lookup failed', $ex);
        $errors['search_title'] = t('Open Library could not be reached. Please enter the details manually or try again later.');
    }
} elseif (!$title && query('search') === '1' && $online) {
    if ($searchTitle === '') {
        $errors['search_title'] = t('Please enter a title.');
    } else {
        try {
            $results = $source === 'ol' ? openlibrary_search($searchTitle, $searchAuthor) : dnb_search($searchTitle, $searchAuthor);
        } catch (Throwable $ex) {
            log_error(($source === 'ol' ? 'Open Library' : 'DNB') . ' search failed', $ex);
            $errors['search_title'] = match (true) {
                $source === 'ol' => t('Open Library could not be reached. Please enter the details manually or try again later.'),
                $useOl           => t('The German National Library could not be reached. Please try Open Library, or enter the details manually.'),
                default          => t('The German National Library could not be reached. Please enter the details manually or try again later.'),
            };
        }
    }
}

if (is_post()) {
    $step = 'form';
    $input = [];
    foreach (array_keys($fields) as $key) {
        $input[$key] = post($key);
    }
    [$data, $errors] = validate_title($input, $title ? $id : null);
    $copies = post('copies');
    if (!$title && (!ctype_digit($copies) || (int)$copies < 1 || (int)$copies > 50)) {
        $errors['copies'] = t('Please enter a number between {min} and {max}.', ['min' => 1, 'max' => 50]);
    }
    $hasRemoteCover = post('fetch_cover') === '1';

    if (!$errors) {
        $savedId = save_title($data, $title ? $id : null);
        $label = title_label($data);

        if (post('remove_cover') === '1') {
            set_title_cover($savedId, null);
        }
        $coverMissing = false;
        if (post('fetch_cover') === '1' && $data['isbn'] !== '' && $online) {
            $cover = fetch_cover($data['isbn']);
            $cover ? set_title_cover($savedId, $cover) : $coverMissing = true;
        }

        if ($title) {
            $diff = audit_diff($title, $data, array_keys($fields));
            if ($diff) {
                audit('book.updated', 'book', $savedId, $label, $diff);
            }
            flash('success', t('Book "{title}" saved.', ['title' => $label]));
        } else {
            $numbers = add_copies($savedId, (int)$copies);
            audit('book.created', 'book', $savedId, $label, ['copies' => implode(', ', $numbers)]);
            flash('success', t('Book "{title}" added. Inventory number(s): {numbers}', ['title' => $label, 'numbers' => implode(', ', $numbers)]));
        }
        if ($coverMissing) {
            flash('info', t('No cover could be found for this ISBN.'));
        }
        if (!$title && post('next') === 'new') {
            redirect('book_edit');
        }
        redirect('book', ['id' => $savedId]);
    }
}

layout_header($title ? t('Edit: {title}', ['title' => title_label($title)]) : t('Add book'), 'books');

if ($step === 'isbn'): ?>
    <form method="get" action="<?= e(page_url('book_edit')) ?>" class="card card-form">
        <?= page_field('book_edit') ?>
        <?php form_section_start(t('Look up by ISBN'), $online
            ? t('Type or scan the ISBN – title, author, publisher and cover are fetched online (sources: {sources}).', ['sources' => book_sources_label()])
            : t('Type or scan the ISBN – the catalogue is checked for it. Looking up book data online is switched off in the settings.')); ?>
            <?php form_field('isbn', ['label' => t('ISBN'), 'type' => 'text', 'required' => true, 'span' => 12,
                'help' => t('ISBN-10 or ISBN-13, with or without hyphens. A barcode scanner works too.')], $isbnInput, $errors['lookup_isbn'] ?? null); ?>
        <?php form_section_end(); ?>
        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> <?= e(t('Look up')) ?></button>
            <a class="btn" href="<?= e(url('book_edit', ['manual' => 1])) ?>"><?= e(t('Enter manually')) ?></a>
            <a class="btn btn-ghost" href="<?= e(url('books')) ?>"><?= e(t('Cancel')) ?></a>
        </div>
    </form>

    <?php if ($online): ?>
    <form method="get" action="<?= e(page_url('book_edit')) ?>" class="card card-form mt">
        <?= page_field('book_edit') ?>
        <input type="hidden" name="search" value="1">
        <?php form_section_start(t('Search by title'), t('For books without an ISBN at hand. Pick the matching edition from the results.')); ?>
            <?php form_field('search_title', ['label' => t('Title'), 'type' => 'text', 'required' => true, 'span' => 6], $searchTitle, $errors['search_title'] ?? null); ?>
            <?php form_field('search_author', ['label' => t('Author'), 'type' => 'text', 'span' => 6], $searchAuthor); ?>
        <?php form_section_end(); ?>
        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> <?= e(t('Look up')) ?></button>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($results !== null): ?>
        <section class="card mt" aria-labelledby="results-title">
            <h2 id="results-title"><?= e($workId !== '' ? t('Editions on Open Library') : ($source === 'ol' ? t('Results on Open Library') : t('Results in the German National Library'))) ?></h2>
            <?php if (!$results): ?>
                <p class="muted"><?= e(t('Nothing found. Try a shorter title, or enter the book manually.')) ?></p>
            <?php endif; ?>
            <?php if ($workId === '' && $useDnb && $useOl): ?>
                <p class="small"><a href="<?= e(url('book_edit', ['search' => 1, 'search_title' => $searchTitle, 'search_author' => $searchAuthor] + ($source === 'ol' ? [] : ['source' => 'ol']))) ?>">
                    <?= e($source === 'ol' ? t('Search the German National Library instead') : t('Not the right book? Search Open Library instead (better for books from abroad)')) ?></a></p>
            <?php endif; ?>
            <?php if ($results): ?>
                <div class="table-scroll" role="region" aria-labelledby="results-title" tabindex="0">
                <table class="table">
                    <thead><tr><th><?= e(t('Title')) ?></th><th><?= e(t('Edition')) ?></th><th><?= e(t('ISBN')) ?></th><th class="right"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th></tr></thead>
                    <tbody>
                    <?php foreach ($results as $r): $existing = $r['isbn'] !== '' ? find_title_by_isbn($r['isbn']) : null; ?>
                        <tr>
                            <td><strong><?= e(title_label($r)) ?></strong><?php if ($r['authors']): ?><br><span class="muted small"><?= e($r['authors']) ?></span><?php endif; ?></td>
                            <td class="small"><?= e(implode(' · ', array_filter([$r['publisher'], $r['published'], $r['language']]))) ?></td>
                            <td class="small nowrap"><?= e($r['isbn'] ?: '–') ?></td>
                            <td class="right nowrap">
                                <?php if ($existing): ?>
                                    <a class="btn btn-sm" href="<?= e(title_url((int)$existing['id'])) ?>"><?= e(t('In catalogue')) ?></a>
                                <?php elseif ($r['isbn'] !== ''): ?>
                                    <a class="btn btn-sm btn-primary" href="<?= e(url('book_edit', ['isbn' => $r['isbn']])) ?>"><?= e(t('Select')) ?></a>
                                <?php else: ?>
                                    <a class="btn btn-sm" href="<?= e(url('book_edit', ['manual' => 1] + array_diff_key($r, ['isbn' => 1, 'work' => 1]))) ?>"><?= e(t('Select')) ?></a>
                                <?php endif; ?>
                                <?php if ($workId === '' && $r['work'] !== ''): ?>
                                    <a class="btn btn-sm btn-ghost" href="<?= e(url('book_edit', ['work' => $r['work'], 'authors' => $r['authors']])) ?>"><?= e(t('All editions')) ?></a>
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
<?php layout_footer(); return; endif; ?>

<form method="post" class="card card-form"<?= $title ? ' action="' . e(url('book_edit', ['id' => $id])) . '"' : ' action="' . e(url('book_edit')) . '"' ?>>
    <?= csrf_field() ?>
    <?php if ($lookupNotice): ?><div class="alert alert-<?= e($lookupNotice[0]) ?>" role="status"><?= e($lookupNotice[1]) ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-error" role="alert"><?= e(t('Please correct the highlighted fields.')) ?></div><?php endif; ?>

    <?php form_section_start(t('Book')); ?>
        <?php foreach (['isbn', 'title', 'subtitle', 'authors', 'genre'] as $key): ?>
            <?php form_field($key, $fields[$key], $data[$key] ?? '', $errors[$key] ?? null); ?>
        <?php endforeach; ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Details'), t('Optional.')); ?>
        <?php foreach (['publisher', 'published', 'pages', 'language', 'description'] as $key): ?>
            <?php form_field($key, $fields[$key], $data[$key] ?? '', $errors[$key] ?? null); ?>
        <?php endforeach; ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Cover'), $online
        ? t('Loaded online (sources: {sources}) and stored on this server.', ['sources' => book_sources_label()])
        : t('Loading covers online is switched off in the settings.')); ?>
        <div class="field span-12 cover-field">
            <?php if ($title): ?><?= book_cover($title) ?><?php endif; ?>
            <div>
                <?php if ($online): ?>
                <label class="checkbox"><input type="checkbox" name="fetch_cover" value="1"<?= $hasRemoteCover ? ' checked' : '' ?>>
                    <?= e($title && $title['cover'] ? t('Replace with the cover found online') : t('Load the cover')) ?></label>
                <?php endif; ?>
                <?php if ($title && $title['cover']): ?>
                    <label class="checkbox"><input type="checkbox" name="remove_cover" value="1"> <?= e(t('Remove cover')) ?></label>
                <?php endif; ?>
                <?php if ($online): ?><div class="help"><?= e(t('Needs an ISBN.')) ?></div><?php endif; ?>
            </div>
        </div>
    <?php form_section_end(); ?>

    <?php if (!$title): ?>
        <?php form_section_start(t('Copies'), t('Each copy gets its own inventory number.')); ?>
            <?php form_field('copies', ['label' => t('Number of copies'), 'type' => 'number', 'required' => true, 'span' => 4], $copies, $errors['copies'] ?? null); ?>
        <?php form_section_end(); ?>
    <?php endif; ?>

    <div class="form-actions bar">
        <button type="submit" class="btn btn-primary"><?= e(t('Save')) ?></button>
        <?php if (!$title): ?>
            <button type="submit" name="next" value="new" class="btn"><?= e(t('Save & add another')) ?></button>
        <?php endif; ?>
        <a href="<?= e($title ? title_url($id) : url('books')) ?>" class="btn btn-ghost"><?= e(t('Cancel')) ?></a>
    </div>
</form>
<?php layout_footer();
