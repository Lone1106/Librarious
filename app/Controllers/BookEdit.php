<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BookData;
use App\Libraries\CoverUpload;
use App\Models\AuditModel;
use App\Models\CopyModel;
use App\Models\GenreModel;
use App\Models\TitleModel;
use Throwable;

/**
 * Add a book (step 1: ISBN lookup or title search in the German National Library / Open Library, step 2: check the
 * data and save) or edit an existing one. Only the services switched on under Settings are used (BookData::SOURCES).
 * Covers are loaded online or uploaded (CoverUpload – an upload wins over "load the cover").
 * Administrators only (see Auth::pageAllowed()).
 */
class BookEdit extends BaseController
{
    public function index(?string $ref = null)
    {
        $titles = model(TitleModel::class);
        $ref ??= query('slug') ?: query('id');
        $title = $titles->findByReference($ref);
        $id    = $title ? (int) $title['id'] : 0;
        if (! $title && $ref !== '') {
            flash('error', t('Book not found.'));

            return $this->redirectTo('books');
        }
        // Opened by number (older link) while books have readable addresses → show that one
        if ($title && ! $this->isPost() && ctype_digit($ref) && $title['slug']) {
            return $this->redirectTo('book_edit', ['id' => $id]);
        }

        $fields                     = TitleModel::fields();
        $genres                     = model(GenreModel::class)->names();
        $fields['genre']['options'] = ['' => t('– no genre –')] + array_combine($genres, $genres);
        if (! $genres) {
            $fields['genre']['help'] = t('No genres yet – set them up under Settings → Genres.');
        }
        $data           = array_map('strval', $title ?? array_fill_keys(array_keys($fields), ''));
        $errors         = [];
        $step           = $title ? 'form' : 'isbn';
        $lookupNotice   = null;  // [type, message] shown above the form
        $isbnInput      = '';
        $hasRemoteCover = false;
        $copies         = '1';
        $searchTitle    = mb_substr(query('search_title'), 0, 200);
        $searchAuthor   = mb_substr(query('search_author'), 0, 200);
        $results        = null;  // title search results or editions of a work (null = no search yet)
        $useDnb         = BookData::sourceEnabled('dnb');
        $useOl          = BookData::sourceEnabled('openlibrary');
        $online         = $useDnb || $useOl;
        $workId         = $useOl && preg_match('/^OL\d+W$/', query('work')) ? query('work') : '';
        // Title search: German National Library (default) or Open Library
        $source = $useOl && (query('source') === 'ol' || ! $useDnb) ? 'ol' : 'dnb';

        if (! $title && ! $this->isPost() && query('isbn') !== '') {
            // Step 1 → 2: look up the ISBN
            $isbnInput = mb_substr(query('isbn'), 0, 30);
            $isbn      = BookData::normalizeIsbn($isbnInput);
            if ($isbn === null) {
                $errors['lookup_isbn'] = t('This is not a valid ISBN. Please check it, or enter the book manually.');
            } elseif ($existing = $titles->findByIsbn($isbn)) {
                flash('info', t('This book is already in the catalogue. You can add another copy here.'));

                return $this->redirectTo('book', ['id' => $existing['id']]);
            } else {
                $step         = 'form';
                $data['isbn'] = $isbn;
                [$found, $lookupNotice, $hasRemoteCover] = $this->lookup($isbn, $useDnb, $useOl);
                if ($found) {
                    $data = $found + $data;
                }
            }
        } elseif (! $title && query('manual') === '1') {
            // Optionally prefilled from a title search result without ISBN
            $step = 'form';
            foreach (['title', 'subtitle', 'authors', 'publisher', 'published', 'language'] as $key) {
                $data[$key] = mb_substr(query($key), 0, 300);
            }
        } elseif (! $title && $workId !== '') {
            try {
                $results = BookData::openLibraryEditions($workId, mb_substr(query('authors'), 0, 300));
            } catch (Throwable $ex) {
                log_error('Open Library editions lookup failed', $ex);
                $errors['search_title'] = t('Open Library could not be reached. Please enter the details manually or try again later.');
            }
        } elseif (! $title && query('search') === '1' && $online) {
            if ($searchTitle === '') {
                $errors['search_title'] = t('Please enter a title.');
            } else {
                try {
                    $results = $source === 'ol' ? BookData::openLibrarySearch($searchTitle, $searchAuthor) : BookData::dnbSearch($searchTitle, $searchAuthor);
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

        if ($this->isPost()) {
            $step  = 'form';
            $input = [];
            foreach (array_keys($fields) as $key) {
                $input[$key] = post($key);
            }
            [$data, $errors] = $titles->validateTitle($input, $title ? $id : null);
            $copies          = post('copies');
            if (! $title) {
                $errors += $this->validationErrors(['copies' => $copies], ['copies' => Book::copiesRule()]);
            }
            $hasRemoteCover = post('fetch_cover') === '1';
            $coverFile      = $this->request->getFile(CoverUpload::FIELD);
            if ($coverRules = CoverUpload::rules($coverFile)) {
                $errors += $this->uploadErrors($coverRules);
            }

            if (! $errors) {
                $upload = null;
                if ($coverRules && ($upload = CoverUpload::store($coverFile)) === null) {
                    $errors[CoverUpload::FIELD] = t('Could not store the uploaded file. Is the uploads/ folder writable?');
                } else {
                    return $this->save($title, $data, (int) $copies, $online, array_keys($fields), $upload);
                }
            }
        }

        // Search results: which editions are in the catalogue already
        foreach ($results ?? [] as $i => $result) {
            $results[$i]['existing_id'] = $result['isbn'] !== '' ? (int) ($titles->findByIsbn($result['isbn'])['id'] ?? 0) : 0;
        }

        return view('pages/book_edit', [
            'title'          => $title ? t('Edit: {title}', ['title' => title_label($title)]) : t('Add book'),
            'active'         => 'books',
            'book'           => $title,
            'id'             => $id,
            'fields'         => $fields,
            'data'           => $data,
            'errors'         => $errors,
            'step'           => $step,
            'lookupNotice'   => $lookupNotice,
            'isbnInput'      => $isbnInput,
            'hasRemoteCover' => $hasRemoteCover,
            'copies'         => $copies,
            'searchTitle'    => $searchTitle,
            'searchAuthor'   => $searchAuthor,
            'results'        => $results,
            'useDnb'         => $useDnb,
            'useOl'          => $useOl,
            'online'         => $online,
            'workId'         => $workId,
            'source'         => $source,
        ]);
    }

    /**
     * Look up an ISBN: German National Library first, then Open Library for books the DNB doesn't know.
     *
     * @return array{array|null, array{string, string}, bool} [form data or null, notice, cover available online]
     */
    private function lookup(string $isbn, bool $useDnb, bool $useOl): array
    {
        $sources = array_filter([
            'DNB'          => $useDnb ? [[BookData::class, 'dnbLookup'], t('Found in the German National Library. Please check the data and save.')] : null,
            'Open Library' => $useOl ? [[BookData::class, 'openLibraryLookup'], t('Found on Open Library. Please check the data and save.')] : null,
        ]);
        $found       = null;
        $foundIn     = null;
        $notice      = null;
        $unreachable = 0;
        foreach ($sources as $name => [$lookup, $message]) {
            try {
                if ($found = $lookup($isbn)) {
                    $notice  = ['success', $message];
                    $foundIn = $name;
                    break;
                }
            } catch (Throwable $ex) {
                log_error("{$name} lookup failed", $ex);
                $unreachable++;
            }
        }
        // The DNB has no descriptions (and no page count for announced books) – take them from Open Library if it
        // knows the book; nice to have, so failures are ignored
        if ($found && $foundIn === 'DNB' && $useOl) {
            try {
                $ol = BookData::openLibraryLookup($isbn) ?? [];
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
            $cover = $found['has_cover'];
            unset($found['has_cover']);

            return [$found, $notice, $cover];
        }
        if (! $sources) {
            return [null, ['info', test_mode()
                ? t('Looking up book data online is disabled in the test version. Please enter the details manually.')
                : t('Looking up book data online is switched off in the settings. Please enter the details manually.')], false];
        }

        return [null, $unreachable === count($sources)
            ? ['warning', t('The book data services could not be reached ({sources}). Please enter the details manually or try again later.', ['sources' => BookData::sourcesLabel()])]
            : ['info', t('This ISBN was not found (searched: {sources}). Please enter the details manually.', ['sources' => BookData::sourcesLabel()])], false];
    }

    /**
     * Save the checked form data (new book with its copies, or changes), set the uploaded cover ($upload, already stored)
     * or fetch one online, log and redirect.
     */
    private function save(?array $title, array $data, int $copies, bool $online, array $fieldKeys, ?string $upload)
    {
        $titles  = model(TitleModel::class);
        $savedId = $titles->saveTitle($data, $title ? (int) $title['id'] : null);
        $label   = title_label($data);

        if ($upload !== null) {
            $titles->setCover($savedId, $upload); // deletes the previous file
        } elseif (post('remove_cover') === '1') {
            $titles->setCover($savedId, null);
        }
        $coverMissing = false;
        if ($upload === null && post('fetch_cover') === '1' && $data['isbn'] !== '' && $online) {
            $cover = BookData::fetchCover($data['isbn']);
            $cover ? $titles->setCover($savedId, $cover) : $coverMissing = true;
        }

        if ($title) {
            $diff = AuditModel::diff($title, $data, $fieldKeys);
            if ($diff) {
                audit('book.updated', 'book', $savedId, $label, $diff);
            }
            flash('success', t('Book "{title}" saved.', ['title' => $label]));
        } else {
            $numbers = model(CopyModel::class)->addCopies($savedId, $copies);
            audit('book.created', 'book', $savedId, $label, ['copies' => implode(', ', $numbers)]);
            flash('success', t('Book "{title}" added. Inventory number(s): {numbers}', ['title' => $label, 'numbers' => implode(', ', $numbers)]));
        }
        if ($coverMissing) {
            flash('info', t('No cover could be found for this ISBN.'));
        }
        if (! $title && post('next') === 'new') {
            return $this->redirectTo('book_edit');
        }

        return $this->redirectTo('book', ['id' => $savedId]);
    }
}
