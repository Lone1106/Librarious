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
use App\Libraries\CoverUpload;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<?php if ($step === 'isbn'): ?>
    <?php // Entering manually is the alternative to both look-ups below, so it sits above them ?>
    <div class="toolbar toolbar-form">
        <p class="muted intro"><?= esc($online ? t('Look the book up by ISBN or title – or enter it manually.') : t('Look the book up by ISBN – or enter it manually.')) ?></p>
        <div class="actions">
            <a class="btn" href="<?= esc(url('book_edit', ['manual' => 1])) ?>"><?= esc(t('Enter manually')) ?></a>
        </div>
    </div>
    <form method="get" action="<?= esc(page_url('book_edit')) ?>" class="card card-form">
        <?= form_section_start(t('Look up by ISBN'), $online
            ? t('Type or scan the ISBN – title, author, publisher and cover are fetched online (sources: {sources}).', ['sources' => BookData::sourcesLabel()])
            : (test_mode()
                ? t('Type or scan the ISBN – the catalogue is checked for it. Looking up book data online is disabled in the test version.')
                : t('Type or scan the ISBN – the catalogue is checked for it. Looking up book data online is switched off in the settings.'))) ?>
            <?php // Scan button inside the field – scans the barcode with the camera (assets/js/scan.js shows it on phones and tablets with a camera) ?>
            <?= form_field('isbn', ['label' => t('ISBN'), 'type' => 'text', 'required' => true, 'span' => 12,
                'help'  => t('ISBN-10 or ISBN-13, with or without hyphens. A barcode scanner works too.'),
                'addon' => '<button type="button" class="input-inset-button" data-isbn-scan="f_isbn" hidden aria-label="' . esc(t('Scan with camera')) . '" title="' . esc(t('Scan with camera')) . '">'
                    . icon('scan-line') . '</button>',
            ], $isbnInput, $errors['lookup_isbn'] ?? null) ?>
        <?= form_section_end() ?>
        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> <?= esc(t('Look up')) ?></button>
            <a class="btn btn-ghost" href="<?= esc(url('books')) ?>"><?= esc(t('Cancel')) ?></a>
        </div>
    </form>
    <dialog class="dialog scan-dialog" data-scan-dialog aria-labelledby="scan-title" data-zxing="<?= esc(asset('vendor/zxing/zxing.min.js')) ?>"
            data-msg-denied="<?= esc(t('No access to the camera. Allow it in your browser settings, or type the ISBN.')) ?>"
            data-msg-error="<?= esc(t('The camera could not be started. Please type the ISBN.')) ?>">
        <div class="dialog-body">
            <h2 id="scan-title" class="dialog-title"><?= esc(t('Scan barcode')) ?></h2>
            <div class="scan-view"><video muted playsinline aria-hidden="true"></video><span class="scan-frame" aria-hidden="true"></span></div>
            <p class="small muted mt" data-scan-status role="status"><?= esc(t('Hold the barcode on the back of the book inside the frame.')) ?></p>
        </div>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-scan-cancel><?= esc(t('Cancel')) ?></button>
        </div>
    </dialog>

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

<form method="post" enctype="multipart/form-data" class="card card-form"<?= $book ? ' action="' . esc(url('book_edit', ['id' => $id])) . '"' : ' action="' . esc(url('book_edit')) . '"' ?>>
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

    <?php $coverError = $errors[CoverUpload::FIELD] ?? null; ?>
    <?= form_section_start(t('Cover'), $online
        ? t('Upload your own image, or load it online (sources: {sources}). Stored on this server.', ['sources' => BookData::sourcesLabel()])
        : t('Upload an image. Stored on this server.')) ?>
        <div class="field span-12<?= $coverError ? ' has-error' : '' ?>">
            <div class="cover-field">
                <div class="upload-preview-frame">
                    <div class="cover-preview" data-upload-preview><?php if ($book && $book['cover']): ?><?= book_cover($book) ?><?php endif; ?></div>
                    <?php /* Shown after "remove": what the book will look like without a cover */ ?>
                    <template data-upload-empty><?= book_cover(['title' => $data['title'] ?: ($book['title'] ?? ''), 'authors' => $data['authors'] ?? ($book['authors'] ?? ''), 'genre' => $data['genre'] ?? ($book['genre'] ?? ''), 'cover' => null]) ?></template>
                    <?= upload_remove_button(t('Remove cover'), $book && $book['cover'] ? 'remove_cover' : null) ?>
                </div>
                <label class="dropzone" data-dropzone>
                    <input type="file" name="<?= CoverUpload::FIELD ?>" accept="image/png,image/jpeg,image/gif,image/webp" class="visually-hidden"
                           aria-describedby="cover-hint<?= $coverError ? ' cover-error' : '' ?>">
                    <?= icon('upload') ?>
                    <span class="dz-title"><strong><?= esc(t('Click to upload')) ?></strong> <?= esc(t('or drag and drop')) ?></span>
                    <span class="dz-hint" id="cover-hint"><?= esc(t('PNG, JPG, GIF or WebP · max. {size} · reduced to {width} × {height} pixels', [
                        'size' => CoverUpload::maxLabel(), 'width' => CoverUpload::MAX_WIDTH, 'height' => CoverUpload::MAX_HEIGHT])) ?></span>
                    <span class="dz-file" data-filename aria-live="polite"></span>
                </label>
            </div>
            <?php if ($coverError): ?><div class="error" id="cover-error" role="alert"><?= esc($coverError) ?></div><?php endif; ?>
            <div class="cover-options">
                <?php if ($online): ?>
                    <label class="checkbox"><input type="checkbox" name="fetch_cover" value="1" data-upload-uncheck<?= $hasRemoteCover ? ' checked' : '' ?>>
                        <?= esc($book && $book['cover'] ? t('Replace with the cover found online') : t('Load the cover')) ?></label>
                <?php endif; ?>
                <?php if ($online): ?><div class="help"><?= esc(t('Loading online needs an ISBN. An uploaded image takes precedence.')) ?></div><?php endif; ?>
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
