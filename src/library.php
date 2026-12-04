<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Library: titles (bibliographic data, at most one per ISBN), copies (physical items with an inventory number)
 * and loans.
 *
 * The state of a copy is derived from its open loan (at most one, enforced by a unique index):
 *   available – no open loan
 *   reserved  – a member reserved it; it waits for pickup until pickup_until
 *   lent      – handed over; due back on due_at (overdue after that)
 * Closed loans (returned / cancelled / expired) form the lending history.
 *
 * Book data and covers come from the German National Library (https://www.dnb.de), with Open Library
 * (https://openlibrary.org) as fallback for books the DNB doesn't know and as source for descriptions. Requests are made by the server and only
 * contain the ISBN or the title/author searched for – no visitor or member data leaves the server. Covers are stored locally in uploads/covers/.
 * Each service can be switched off under Settings (BOOK_SOURCES); a switched-off service is never contacted.
 */

const COVER_DIR = UPLOAD_DIR . '/covers';
const MAX_COVER_BYTES = 3 * 1024 * 1024;
const COVER_TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

/** External book data services: key → [name, what it is used for]. Each can be switched off under Settings. */
const BOOK_SOURCES = [
    'dnb'         => ['German National Library', 'Book data and publisher covers. Knows nearly every book published in Germany.'],
    'openlibrary' => ['Open Library', 'Book data, descriptions and covers. Better for books from abroad; also lists all editions of a book.'],
];

/** Is the book data service $key (see BOOK_SOURCES) switched on? Both are on unless switched off under Settings. */
function book_source_enabled(string $key): bool
{
    return setting('source_' . $key, '1') === '1';
}

/** Keys of the switched-on book data services, in order of preference. */
function enabled_book_sources(): array
{
    return array_values(array_filter(array_keys(BOOK_SOURCES), 'book_source_enabled'));
}

/** Names of the switched-on services for texts, e.g. "German National Library, Open Library". */
function book_sources_label(): string
{
    return implode(', ', array_map(fn($k) => t(BOOK_SOURCES[$k][0]), enabled_book_sources()));
}

/** After this many days, returned loans are detached from the member – a reading history is personal data. */
const LOAN_HISTORY_DAYS = 365;

/** SQL condition for loans that block a copy. */
const OPEN_LOAN_SQL = "status IN ('reserved', 'lent')";

/** Lending settings: key → [default, min, max, label]. Stored in the settings table, edited under Settings. */
const LENDING_SETTINGS = [
    'loan_days'     => [28, 1, 365, 'Loan period (days)'],
    'pickup_days'   => [7, 1, 60, 'Pickup period for reservations (days)'],
    'max_loans'     => [5, 1, 99, 'Max. books per member'],
    'reminder_days' => [2, 0, 30, 'Reminder before due date (days)'],
];

function lending_setting(string $key): int
{
    [$default, $min, $max] = LENDING_SETTINGS[$key];
    $v = setting($key, (string)$default);
    return ctype_digit($v) ? max($min, min($max, (int)$v)) : $default;
}

// ------------------------------------------------------------------------------------------- ISBN

/** Normalise an ISBN-10 or ISBN-13 (with or without hyphens/spaces) to ISBN-13. Null if invalid. */
function normalize_isbn(string $raw): ?string
{
    $s = strtoupper((string)preg_replace('/[\s\-]/', '', $raw));
    if (preg_match('/^\d{9}[\dX]$/', $s)) {
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $sum += ($s[$i] === 'X' ? 10 : (int)$s[$i]) * (10 - $i);
        }
        if ($sum % 11 !== 0) {
            return null;
        }
        $s = '978' . substr($s, 0, 9);
        return $s . isbn13_check_digit($s);
    }
    if (preg_match('/^97[89]\d{10}$/', $s)) {
        return isbn13_check_digit(substr($s, 0, 12)) === $s[12] ? $s : null;
    }
    return null;
}

function isbn13_check_digit(string $first12): string
{
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int)$first12[$i] * ($i % 2 ? 3 : 1);
    }
    return (string)((10 - $sum % 10) % 10);
}

// ------------------------------------------------------------------------------------------- Open Library

/**
 * HTTPS GET with timeouts and a size limit. Returns [status code, body] or null if the request failed.
 * Uses cURL when available, otherwise PHP's stream wrapper (needs allow_url_fopen).
 */
function http_get(string $url, int $maxBytes): ?array
{
    $ua = APP_NAME . '/1.0 (library management software)';
    if (function_exists('curl_init')) {
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 3,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT  => 5,
            CURLOPT_TIMEOUT         => 12,
            CURLOPT_USERAGENT       => $ua,
            CURLOPT_WRITEFUNCTION   => function ($ch, string $chunk) use (&$body, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    return 0; // abort: too large
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        if ($ok === false) {
            log_error('HTTP request failed: ' . $url . ' – ' . $error);
            return null;
        }
        return [$status, $body];
    }

    if (!ini_get('allow_url_fopen')) {
        log_error('HTTP request impossible: neither cURL nor allow_url_fopen is available.');
        return null;
    }
    $ctx = stream_context_create(['http' => [
        'timeout' => 12, 'user_agent' => $ua, 'follow_location' => 1, 'max_redirects' => 3, 'ignore_errors' => true,
    ]]);
    $h = @fopen($url, 'rb', false, $ctx);
    if (!$h) {
        log_error('HTTP request failed: ' . $url);
        return null;
    }
    $body = stream_get_contents($h, $maxBytes + 1);
    $meta = stream_get_meta_data($h);
    fclose($h);
    if ($body === false || strlen($body) > $maxBytes) {
        return null;
    }
    $status = 0;
    foreach ($meta['wrapper_data'] ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$line, $m)) {
            $status = (int)$m[1]; // the last status line wins (after redirects)
        }
    }
    return [$status, $body];
}

/** Three-letter MARC language codes (as used by Open Library) → English names (translation keys). */
const BOOK_LANGUAGES = [
    'eng' => 'English', 'ger' => 'German', 'fre' => 'French', 'spa' => 'Spanish', 'ita' => 'Italian',
    'dut' => 'Dutch', 'por' => 'Portuguese', 'swe' => 'Swedish', 'dan' => 'Danish', 'nor' => 'Norwegian',
    'fin' => 'Finnish', 'pol' => 'Polish', 'cze' => 'Czech', 'rus' => 'Russian', 'tur' => 'Turkish',
    'gre' => 'Greek', 'lat' => 'Latin', 'jpn' => 'Japanese', 'chi' => 'Chinese', 'ara' => 'Arabic',
];

/**
 * Look up a book by ISBN-13. Returns form data (see title_fields()) plus 'has_cover', or null if Open Library
 * doesn't know the ISBN. Throws RuntimeException if Open Library can't be reached.
 */
function openlibrary_lookup(string $isbn): ?array
{
    if (!book_source_enabled('openlibrary')) {
        return null;
    }
    $res = http_get('https://openlibrary.org/api/books?bibkeys=ISBN:' . $isbn . '&format=json&jscmd=data', 1024 * 1024);
    if (!$res || $res[0] !== 200) {
        throw new RuntimeException('Open Library lookup failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
    }
    $book = json_decode($res[1], true)['ISBN:' . $isbn] ?? null;
    if (!is_array($book) || trim((string)($book['title'] ?? '')) === '') {
        return null;
    }
    $names = function (mixed $list): string {
        $out = [];
        foreach (is_array($list) ? $list : [] as $item) {
            $name = trim((string)(is_array($item) ? ($item['name'] ?? '') : $item));
            if ($name !== '' && !in_array($name, $out, true)) {
                $out[] = $name;
            }
        }
        return implode(', ', $out);
    };
    $clip = fn(mixed $v, int $max = 300) => mb_substr(trim((string)(is_scalar($v) ? $v : '')), 0, $max);

    $data = [
        'isbn'        => $isbn,
        'title'       => $clip($book['title']),
        'subtitle'    => $clip($book['subtitle'] ?? ''),
        'authors'     => $clip($names($book['authors'] ?? []) ?: ($book['by_statement'] ?? '')),
        'publisher'   => $clip($names($book['publishers'] ?? [])),
        'published'   => $clip($book['publish_date'] ?? '', 50),
        'pages'       => (int)($book['number_of_pages'] ?? 0) > 0 ? (string)(int)$book['number_of_pages'] : '',
        'language'    => '',
        'description' => '',
        'has_cover'   => !empty($book['cover']),
    ];

    // Language and description are only in the edition details – nice to have, so failures are ignored
    $res = http_get('https://openlibrary.org/api/books?bibkeys=ISBN:' . $isbn . '&format=json&jscmd=details', 1024 * 1024);
    $details = $res && $res[0] === 200 ? (json_decode($res[1], true)['ISBN:' . $isbn]['details'] ?? null) : null;
    if (is_array($details)) {
        $code = basename((string)($details['languages'][0]['key'] ?? ''));
        $data['language'] = isset(BOOK_LANGUAGES[$code]) ? t(BOOK_LANGUAGES[$code]) : $clip($code, 50);
        $desc = $details['description'] ?? '';
        $data['description'] = $clip(is_array($desc) ? ($desc['value'] ?? '') : $desc, 5000);
    }
    return $data;
}

/**
 * Search Open Library by title (and optionally author). Returns up to $limit candidates – one per work, using the
 * edition that best matches the UI language – each with title, subtitle, authors, publisher, published, language
 * and isbn ('' if the edition has none). Throws RuntimeException if Open Library can't be reached.
 */
function openlibrary_search(string $title, string $author = '', int $limit = 10): array
{
    if (!book_source_enabled('openlibrary')) {
        return [];
    }
    // Any author term in the query makes Open Library drop the matching editions (and with them the ISBNs),
    // so we search by title only and filter by author here – fetching more works to filter from.
    $params = ['title' => $title, 'limit' => $author !== '' ? 50 : $limit, 'lang' => lang(), 'fields' => implode(',', [
        'key', 'title', 'subtitle', 'author_name', 'first_publish_year',
        'editions', 'editions.title', 'editions.subtitle', 'editions.isbn', 'editions.publisher',
        'editions.publish_date', 'editions.language',
    ])];
    $res = http_get('https://openlibrary.org/search.json?' . http_build_query($params), 2 * 1024 * 1024);
    if (!$res || $res[0] !== 200) {
        throw new RuntimeException('Open Library search failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
    }
    $clip = fn(mixed $v, int $max = 300) => mb_substr(trim((string)(is_scalar($v) ? $v : '')), 0, $max);
    $first = fn(mixed $list) => is_array($list) ? ($list[0] ?? '') : $list;

    $out = [];
    foreach (json_decode($res[1], true)['docs'] ?? [] as $work) {
        $ed = $work['editions']['docs'][0] ?? [];
        $isbn = '';
        foreach ((array)($ed['isbn'] ?? []) as $raw) {
            if ($n = normalize_isbn((string)$raw)) {
                $isbn = $n;
                break;
            }
        }
        $code = (string)$first($ed['language'] ?? '');
        $row = [
            'work'      => preg_match('#^/works/(OL\d+W)$#', (string)($work['key'] ?? ''), $m) ? $m[1] : '',
            'isbn'      => $isbn,
            'title'     => $clip($ed['title'] ?? $work['title'] ?? ''),
            'subtitle'  => $clip($ed['subtitle'] ?? $work['subtitle'] ?? ''),
            'authors'   => $clip(implode(', ', array_unique(array_map('strval', (array)($work['author_name'] ?? []))))),
            'publisher' => $clip($first($ed['publisher'] ?? ''), 200),
            'published' => $clip($first($ed['publish_date'] ?? '') ?: ($work['first_publish_year'] ?? ''), 50),
            'language'  => isset(BOOK_LANGUAGES[$code]) ? t(BOOK_LANGUAGES[$code]) : $clip($code, 50),
        ];
        if ($row['title'] !== '' && ($author === '' || mb_stripos($row['authors'], $author) !== false)) {
            $out[] = $row;
        }
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

/**
 * All editions of an Open Library work (ID like OL14871157W), in the same shape as openlibrary_search() results.
 * Editions in the UI language come first, then those with an ISBN. The editions list has no author names, so the
 * caller passes them on from the search. Throws RuntimeException if Open Library can't be reached.
 */
function openlibrary_editions(string $workId, string $authors = ''): array
{
    if (!book_source_enabled('openlibrary')) {
        return [];
    }
    $res = http_get('https://openlibrary.org/works/' . $workId . '/editions.json?limit=100', 2 * 1024 * 1024);
    if (!$res || $res[0] !== 200) {
        throw new RuntimeException('Open Library editions lookup failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
    }
    $clip = fn(mixed $v, int $max = 300) => mb_substr(trim((string)(is_scalar($v) ? $v : '')), 0, $max);
    $uiCode = ['en' => 'eng', 'de' => 'ger'][lang()] ?? '';

    $out = [];
    foreach (json_decode($res[1], true)['entries'] ?? [] as $ed) {
        $isbn = '';
        foreach (array_merge((array)($ed['isbn_13'] ?? []), (array)($ed['isbn_10'] ?? [])) as $raw) {
            if ($n = normalize_isbn((string)$raw)) {
                $isbn = $n;
                break;
            }
        }
        $code = basename((string)($ed['languages'][0]['key'] ?? ''));
        $row = [
            'work'      => $workId,
            'isbn'      => $isbn,
            'title'     => $clip($ed['title'] ?? ''),
            'subtitle'  => $clip($ed['subtitle'] ?? ''),
            'authors'   => $clip($authors),
            'publisher' => $clip(((array)($ed['publishers'] ?? []))[0] ?? '', 200),
            'published' => $clip($ed['publish_date'] ?? '', 50),
            'language'  => isset(BOOK_LANGUAGES[$code]) ? t(BOOK_LANGUAGES[$code]) : $clip($code, 50),
            '_rank'     => ($code === $uiCode ? 0 : 2) + ($isbn !== '' ? 0 : 1),
        ];
        if ($row['title'] !== '') {
            $out[] = $row;
        }
    }
    usort($out, fn($a, $b) => $a['_rank'] <=> $b['_rank']);
    return array_map(fn($r) => array_diff_key($r, ['_rank' => 1]), $out);
}

// ------------------------------------------------------------------------------------------- Deutsche Nationalbibliothek

/**
 * Query the catalogue of the German National Library (DNB) – the primary source for book data; it covers nearly
 * every book published in Germany. $cql is a CQL query such as 'isbn=9783257229530'. Returns the parsed records
 * (see dnb_record()). Throws RuntimeException if the DNB can't be reached.
 */
function dnb_query(string $cql, int $max): array
{
    if (!book_source_enabled('dnb')) {
        return [];
    }
    $res = http_get('https://services.dnb.de/sru/dnb?version=1.1&operation=searchRetrieve&recordSchema=MARC21-xml'
        . '&maximumRecords=' . $max . '&query=' . rawurlencode($cql), 4 * 1024 * 1024);
    if (!$res || $res[0] !== 200) {
        throw new RuntimeException('DNB request failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
    }
    $doc = new DOMDocument();
    if (!@$doc->loadXML($res[1], LIBXML_NONET)) {
        throw new RuntimeException('DNB request failed (invalid XML)');
    }
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('m', 'http://www.loc.gov/MARC21/slim');
    $out = [];
    foreach ($xp->query('//m:record') as $rec) {
        if ($row = dnb_record($xp, $rec)) {
            $out[] = $row;
        }
    }
    return $out;
}

/**
 * One MARC 21 record → title form data plus 'printed' (false for e-books, audiobooks …) and 'lang_code' (MARC
 * language code).
 * Null if the record has no title.
 */
function dnb_record(DOMXPath $xp, DOMNode $rec): ?array
{
    // All values of subfield $code in datafields $tag; MARC sort markers (U+0098/U+009C, as in "\u{98}Der\u{9C} …"),
    // brackets around inferred data ("[2025]") and trailing ISBD punctuation are removed.
    $sub = function (string $tag, string $code) use ($xp, $rec): array {
        $out = [];
        foreach ($xp->query("m:datafield[@tag='$tag']/m:subfield[@code='$code']", $rec) as $node) {
            $v = str_replace(["\u{98}", "\u{9C}", '[', ']'], '', $node->textContent);
            $v = trim(rtrim(trim($v), " /:;,."));
            if ($v !== '' && !in_array($v, $out, true)) {
                $out[] = $v;
            }
        }
        return $out;
    };
    $clip = fn(string $v, int $max = 300) => mb_substr($v, 0, $max);

    $title = implode(' ', $sub('245', 'a'));
    if ($title === '') {
        return null;
    }
    $isbn = '';
    foreach ($sub('020', 'a') as $raw) {
        if ($n = normalize_isbn($raw)) {
            $isbn = $n;
            break;
        }
    }
    // Authors are stored as "Last, First" → "First Last"
    $authors = array_map(fn($n) => preg_match('/^([^,]+),\s*(.+)$/', $n, $m) ? "$m[2] $m[1]" : $n,
        array_merge($sub('100', 'a'), $sub('700', 'a')));
    $code = $sub('041', 'a')[0] ?? '';
    preg_match('/(\d+)\s*S\b/', $sub('300', 'a')[0] ?? '', $pages);
    $c007 = $xp->query("m:controlfield[@tag='007']", $rec)->item(0);
    $leader = $xp->query('m:leader', $rec)->item(0);
    $type = $leader ? substr($leader->textContent, 6, 1) : 'a'; // a/t: text, i/j: sound recording, …

    return [
        'isbn'        => $isbn,
        'title'       => $clip($title),
        'subtitle'    => $clip($sub('245', 'b')[0] ?? ''),
        'authors'     => $clip(implode(', ', $authors)),
        'publisher'   => $clip(($sub('264', 'b') ?: $sub('260', 'b'))[0] ?? '', 200),
        'published'   => $clip(($sub('264', 'c') ?: $sub('260', 'c'))[0] ?? '', 50),
        'pages'       => isset($pages[1]) && (int)$pages[1] > 0 ? (string)(int)$pages[1] : '',
        'language'    => isset(BOOK_LANGUAGES[$code]) ? t(BOOK_LANGUAGES[$code]) : $clip($code, 50),
        'description' => '',
        'printed'     => in_array($type, ['a', 't'], true) && !($c007 && str_starts_with($c007->textContent, 'c')),
        'lang_code'   => $code,
    ];
}

/** Look up a book by ISBN-13 in the DNB. Same return value as openlibrary_lookup(). */
function dnb_lookup(string $isbn): ?array
{
    $row = dnb_query('isbn=' . $isbn, 1)[0] ?? null;
    if (!$row) {
        return null;
    }
    $row['isbn'] = $isbn;
    $row['has_cover'] = true; // unknown until fetched – fetch_cover() also asks the DNB
    return array_diff_key($row, ['printed' => 1, 'lang_code' => 1]);
}

/**
 * Search the DNB by title (and optionally author). Returns up to $limit printed editions, in the same shape as
 * openlibrary_search() results ('work' is always ''). The DNB also matches translations and books about the title,
 * so editions with exactly the searched title come first, then those whose title contains all search words; within
 * that, editions in the UI language and with an ISBN first, otherwise newest first, as the DNB sorts them.
 */
function dnb_search(string $title, string $author = '', int $limit = 20): array
{
    $words = fn(string $s) => array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)));
    $cql = implode(' and ', array_map(fn($w) => 'tit="' . $w . '"', $words($title)));
    foreach ($words($author) as $w) {
        $cql .= ' and per="' . $w . '"';
    }
    if ($cql === '' || str_starts_with($cql, ' and')) {
        return [];
    }
    $uiCode = ['en' => 'eng', 'de' => 'ger'][lang()] ?? '';
    $wanted = $words($title);

    $rows = [];
    foreach (dnb_query($cql, 100) as $i => $r) {
        if (!$r['printed']) {
            continue;
        }
        // 0: same title, 4: title contains all search words, 8: neither (translation, book about it …)
        $own = array_values($words($r['title']));
        $match = $own === array_values($wanted) ? 0 : (array_diff($wanted, $own) ? 8 : 4);
        $rank = $match + ($r['lang_code'] === $uiCode ? 0 : 2) + ($r['isbn'] !== '' ? 0 : 1);
        $rows[] = [$rank, $i, ['work' => ''] + array_diff_key($r, ['printed' => 1, 'lang_code' => 1, 'pages' => 1, 'description' => 1])];
    }
    usort($rows, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
    return array_column(array_slice($rows, 0, $limit), 2);
}

// ------------------------------------------------------------------------------------------- covers

/**
 * Download the cover for an ISBN into uploads/covers/ – from the DNB (publisher covers via MVB), otherwise from
 * Open Library (only the switched-on services). Returns the file name or null.
 */
function fetch_cover(string $isbn): ?string
{
    $urls = [
        'dnb'         => 'https://portal.dnb.de/opac/mvb/cover?isbn=' . $isbn,
        'openlibrary' => 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false',
    ];
    $info = false;
    foreach (array_intersect_key($urls, array_flip(enabled_book_sources())) as $url) {
        $res = http_get($url, MAX_COVER_BYTES);
        $info = $res && $res[0] === 200 && $res[1] !== '' ? @getimagesizefromstring($res[1]) : false;
        if ($info && isset(COVER_TYPES[$info[2]]) && $info[0] >= 20 && $info[1] >= 20) {
            break; // an image, and not a 1×1 placeholder
        }
        $info = false;
    }
    if (!$info) {
        return null;
    }
    if (!is_dir(COVER_DIR) && !@mkdir(COVER_DIR, 0775, true) && !is_dir(COVER_DIR)) {
        log_error('Cannot create the cover folder ' . COVER_DIR);
        return null;
    }
    $name = 'cover-' . bin2hex(random_bytes(8)) . '.' . COVER_TYPES[$info[2]];
    if (file_put_contents(COVER_DIR . '/' . $name, $res[1]) === false) {
        log_error('Cannot write cover file ' . $name);
        return null;
    }
    @chmod(COVER_DIR . '/' . $name, 0644);
    return $name;
}

function delete_cover(?string $name): void
{
    $name = basename((string)$name);
    if ($name !== '' && is_file(COVER_DIR . '/' . $name)) {
        @unlink(COVER_DIR . '/' . $name);
    }
}

function cover_url(array $title): ?string
{
    $name = basename((string)($title['cover'] ?? ''));
    return $name !== '' && is_file(COVER_DIR . '/' . $name) ? base_path() . 'uploads/covers/' . rawurlencode($name) : null;
}

// ------------------------------------------------------------------------------------------- titles

/** Title form fields (labels in English = translation keys). */
function title_fields(): array
{
    $f = [
        'isbn'        => ['label' => 'ISBN', 'type' => 'text', 'span' => 6, 'help' => 'ISBN-10 or ISBN-13. Optional for books without an ISBN.'],
        'title'       => ['label' => 'Title', 'type' => 'text', 'required' => true, 'span' => 12],
        'subtitle'    => ['label' => 'Subtitle', 'type' => 'text', 'span' => 12],
        'authors'     => ['label' => 'Author(s)', 'type' => 'text', 'span' => 12, 'help' => 'Several authors separated by commas.'],
        'genre'       => ['label' => 'Genre', 'type' => 'select', 'options' => [], 'span' => 6, 'help' => 'The list of genres is maintained under Settings → Genres.'],
        'publisher'   => ['label' => 'Publisher', 'type' => 'text', 'span' => 6],
        'published'   => ['label' => 'Published', 'type' => 'text', 'span' => 6],
        'pages'       => ['label' => 'Pages', 'type' => 'number', 'span' => 6],
        'language'    => ['label' => 'Language', 'type' => 'text', 'span' => 6],
        'description' => ['label' => 'Description', 'type' => 'textarea', 'span' => 12],
    ];
    foreach ($f as &$field) {
        $field['label'] = t($field['label']);
        if (isset($field['help'])) {
            $field['help'] = t($field['help']);
        }
    }
    return $f;
}

/** All genres in use with their number of titles, most used first. */
function title_genres(): array
{
    return db()->query("SELECT genre, COUNT(*) AS n FROM titles WHERE genre IS NOT NULL AND genre != ''
        GROUP BY genre ORDER BY n DESC, genre COLLATE ALPHA")->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** The genres administrators have set up (Settings → Genres), alphabetically. */
function genre_list(): array
{
    return db()->query('SELECT name FROM genres ORDER BY name COLLATE ALPHA')->fetchAll(PDO::FETCH_COLUMN);
}

function find_genre(int $id): ?array
{
    $st = db()->prepare('SELECT g.*, (SELECT COUNT(*) FROM titles t WHERE t.genre = g.name) AS books FROM genres g WHERE g.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Check a genre name (single spaces, 1–60 characters, not taken – case doesn't count). Returns [name, error|null]. */
function validate_genre_name(string $name, ?int $exceptId = null): array
{
    $name = trim((string)preg_replace('/\s+/u', ' ', $name));
    if ($name === '' || mb_strlen($name) > 60) {
        return [$name, t('Please enter a name (max. {max} characters).', ['max' => 60])];
    }
    $st = db()->prepare('SELECT 1 FROM genres WHERE fold(name) = fold(?) AND id != ?');
    $st->execute([$name, $exceptId ?? 0]);
    return [$name, $st->fetchColumn() ? t('This genre already exists.') : null];
}

function add_genre(string $name): int
{
    db()->prepare('INSERT INTO genres (name, created_at) VALUES (?, ?)')->execute([$name, now()]);
    return (int)db()->lastInsertId();
}

/** Rename a genre – its books move along. */
function rename_genre(array $genre, string $name): void
{
    $db = db();
    $db->beginTransaction();
    $db->prepare('UPDATE titles SET genre = ? WHERE genre = ?')->execute([$name, $genre['name']]);
    $db->prepare('UPDATE genres SET name = ? WHERE id = ?')->execute([$name, $genre['id']]);
    $db->commit();
}

/** Delete a genre – its books keep no genre. */
function delete_genre(array $genre): void
{
    $db = db();
    $db->beginTransaction();
    $db->prepare('UPDATE titles SET genre = NULL WHERE genre = ?')->execute([$genre['name']]);
    $db->prepare('DELETE FROM genres WHERE id = ?')->execute([$genre['id']]);
    $db->commit();
}

function find_title(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM titles WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function find_title_by_isbn(string $isbn): ?array
{
    $st = db()->prepare('SELECT * FROM titles WHERE isbn = ?');
    $st->execute([$isbn]);
    return $st->fetch() ?: null;
}

/** Address of a book's page (/book/<slug> – see page_url()). */
function title_url(int $id): string
{
    return url('book', ['id' => $id]);
}

/** Letters with accents and the like, spelled for addresses (everything else that isn't a–z or 0–9 becomes "-"). */
const SLUG_LETTERS = [
    'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'å' => 'a',
    'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ā' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c', 'č' => 'c',
    'ď' => 'd', 'đ' => 'd', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ę' => 'e', 'ě' => 'e',
    'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'ı' => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
    'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ō' => 'o', 'ő' => 'o', 'ř' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's',
    'ť' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ū' => 'u', 'ů' => 'u', 'ű' => 'u', 'ý' => 'y', 'ÿ' => 'y',
    'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
];

/** "Die Vermessung der Welt" → "die-vermessung-der-welt" (a–z, 0–9 and "-", max. 80 characters). */
function slugify(string $text): string
{
    // A fixed table instead of iconv – its transliteration differs between servers (é → "e" or "'e")
    $text = strtr(mb_strtolower($text), SLUG_LETTERS);
    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    return trim(substr($slug, 0, 80), '-');
}

/**
 * Slug for a book: from its title; "-2", "-3" … if another book has it already ($taken). Never only digits –
 * /book/1984 would be read as an id – so "1984" becomes "1984-george-orwell" (or "1984-book").
 */
function title_slug_for(array $title, callable $taken): string
{
    $base = slugify((string)$title['title']) ?: 'book';
    if (ctype_digit($base)) {
        $base = trim(substr($base . '-' . (slugify((string)($title['authors'] ?? '')) ?: 'book'), 0, 80), '-');
    }
    $slug = $base;
    for ($n = 2; $taken($slug); $n++) {
        $slug = $base . '-' . $n;
    }
    return $slug;
}

/** Slug of a book by id (all loaded at once – lists link many books). $reset after a book was saved. */
function title_slug(int $id, bool $reset = false): ?string
{
    static $slugs = null;
    if ($reset) {
        $slugs = null;
        return null;
    }
    $slugs ??= db()->query('SELECT id, slug FROM titles')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $slugs[$id] ?? null;
}

/** The book a page was opened for: /book/<slug>, or ?id= (older links, no short addresses). */
function requested_title(): ?array
{
    if (query('slug') !== '') {
        $st = db()->prepare('SELECT * FROM titles WHERE slug = ?');
        $st->execute([query('slug')]);
        return $st->fetch() ?: null;
    }
    return query('id') !== '' ? find_title((int)query('id')) : null;
}

/** "Title: Subtitle" */
function title_label(array $t): string
{
    return trim((string)$t['title']) . ($t['subtitle'] ?? '' ? ': ' . $t['subtitle'] : '');
}

/** Validate title data. Returns [data, errors]. */
function validate_title(array $input, ?int $id = null): array
{
    $data = [];
    $errors = [];
    $limits = ['title' => 300, 'subtitle' => 300, 'authors' => 300, 'genre' => 60, 'publisher' => 200, 'published' => 50, 'language' => 50, 'description' => 5000];
    foreach (array_keys(title_fields()) as $key) {
        $data[$key] = trim((string)($input[$key] ?? ''));
        if (isset($limits[$key]) && mb_strlen($data[$key]) > $limits[$key]) {
            $errors[$key] = t('Please enter at most {max} characters.', ['max' => $limits[$key]]);
        }
    }
    if ($data['title'] === '') {
        $errors['title'] = t('Please enter a title.');
    }
    if ($data['genre'] !== '' && !in_array($data['genre'], genre_list(), true)) {
        $errors['genre'] = t('Invalid selection.');
    }
    if ($data['isbn'] !== '') {
        $isbn = normalize_isbn($data['isbn']);
        if ($isbn === null) {
            $errors['isbn'] = t('This is not a valid ISBN.');
        } else {
            $data['isbn'] = $isbn;
            $other = find_title_by_isbn($isbn);
            if ($other && (int)$other['id'] !== (int)$id) {
                $errors['isbn'] = t('A book with this ISBN already exists: "{title}".', ['title' => title_label($other)]);
            }
        }
    }
    if ($data['pages'] !== '' && (!ctype_digit($data['pages']) || (int)$data['pages'] < 1 || (int)$data['pages'] > 100000)) {
        $errors['pages'] = t('Please enter a whole number.');
    }
    return [$data, $errors];
}

function save_title(array $data, ?int $id = null): int
{
    $cols = array_keys(title_fields());
    $values = array_map(fn($c) => ($data[$c] ?? '') === '' ? null : $data[$c], $cols);
    if ($id) {
        $set = implode(', ', array_map(fn($c) => "$c = ?", $cols));
        db()->prepare("UPDATE titles SET $set, updated_at = ? WHERE id = ?")->execute([...$values, now(), $id]);
        update_title_slug($id);
        return $id;
    }
    $placeholders = implode(', ', array_fill(0, count($cols) + 2, '?'));
    db()->prepare('INSERT INTO titles (' . implode(', ', $cols) . ", created_at, updated_at) VALUES ($placeholders)")
        ->execute([...$values, now(), now()]);
    $id = (int)db()->lastInsertId();
    update_title_slug($id);
    return $id;
}

/** Give a book the slug of its (new) title – only if the title changed, so its address stays the same otherwise. */
function update_title_slug(int $id): void
{
    $title = find_title($id);
    if (!$title) {
        return;
    }
    $base = title_slug_for($title, fn() => false); // the slug without a "-2" suffix
    if ($title['slug'] !== null && preg_match('/^' . preg_quote($base, '/') . '(-\d+)?$/', $title['slug'])) {
        return;
    }
    $st = db()->prepare('SELECT 1 FROM titles WHERE slug = ? AND id != ?');
    $slug = title_slug_for($title, function (string $s) use ($st, $id): bool {
        $st->execute([$s, $id]);
        return (bool)$st->fetchColumn();
    });
    db()->prepare('UPDATE titles SET slug = ? WHERE id = ?')->execute([$slug, $id]);
    title_slug(0, true);
}

function set_title_cover(int $id, ?string $cover): void
{
    $old = find_title($id)['cover'] ?? null;
    db()->prepare('UPDATE titles SET cover = ? WHERE id = ?')->execute([$cover, $id]);
    if ($old && $old !== $cover) {
        delete_cover($old);
    }
}

/**
 * Delete a title with all copies and their loan history – not while a copy is reserved or lent (returns false then).
 * Check and delete run in one write transaction, so no reservation can slip in between and be deleted with it.
 */
function delete_title(array $title): bool
{
    $db = db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        if (title_open_loans((int)$title['id']) > 0) {
            $db->exec('ROLLBACK');
            return false;
        }
        $db->prepare('DELETE FROM titles WHERE id = ?')->execute([$title['id']]);
        audit('book.deleted', 'book', (int)$title['id'], title_label($title));
        $db->exec('COMMIT');
    } catch (Throwable $ex) {
        $db->exec('ROLLBACK');
        throw $ex;
    }
    delete_cover($title['cover']);
    return true;
}

function title_open_loans(int $titleId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM loans l JOIN copies c ON c.id = l.copy_id WHERE c.title_id = ? AND l.' . OPEN_LOAN_SQL);
    $st->execute([$titleId]);
    return (int)$st->fetchColumn();
}

/** SQL columns with the number of copies and available copies of title t. */
function title_count_columns(): string
{
    return "(SELECT COUNT(*) FROM copies c WHERE c.title_id = t.id) AS copies_total,
            (SELECT COUNT(*) FROM copies c WHERE c.title_id = t.id
                AND NOT EXISTS (SELECT 1 FROM loans l WHERE l.copy_id = c.id AND l." . OPEN_LOAN_SQL . ")) AS copies_available";
}

// ------------------------------------------------------------------------------------------- copies

function next_inventory_no(): string
{
    $max = db()->query("SELECT MAX(CAST(inventory_no AS INTEGER)) FROM copies WHERE inventory_no GLOB '[0-9]*'")->fetchColumn();
    return (string)((int)$max + 1);
}

/** Add $count copies of a title. Returns the new inventory numbers. */
function add_copies(int $titleId, int $count, string $note = ''): array
{
    $numbers = [];
    $db = db();
    $db->exec('BEGIN IMMEDIATE'); // so two admins can't get the same inventory numbers
    try {
        for ($i = 0; $i < $count; $i++) {
            $no = next_inventory_no();
            $db->prepare('INSERT INTO copies (title_id, inventory_no, note, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$titleId, $no, $note !== '' ? $note : null, now()]);
            $numbers[] = $no;
        }
        $db->exec('COMMIT');
    } catch (Throwable $ex) {
        $db->exec('ROLLBACK');
        throw $ex;
    }
    return $numbers;
}

/** Remove a copy with its lending history – not while it is reserved or lent (returns false then). */
function delete_copy(array $copy): bool
{
    $db = db();
    $db->exec('BEGIN IMMEDIATE'); // check and delete together, so no reservation can slip in between
    try {
        $st = $db->prepare('SELECT 1 FROM loans WHERE copy_id = ? AND ' . OPEN_LOAN_SQL);
        $st->execute([$copy['id']]);
        if ($st->fetchColumn()) {
            $db->exec('ROLLBACK');
            return false;
        }
        $db->prepare('DELETE FROM copies WHERE id = ?')->execute([$copy['id']]);
        $db->exec('COMMIT');
    } catch (Throwable $ex) {
        $db->exec('ROLLBACK');
        throw $ex;
    }
    return true;
}

function find_copy(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM copies WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Copies of a title with their open loan (if any) and the borrower. */
function title_copies(int $titleId): array
{
    $st = db()->prepare("SELECT c.*, l.id AS loan_id, l.status AS loan_status, l.member_id, l.reserved_at, l.pickup_until,
                l.lent_at, l.due_at, m.first_name, m.last_name, m.anonymised_at
            FROM copies c
            LEFT JOIN loans l ON l.copy_id = c.id AND l." . OPEN_LOAN_SQL . "
            LEFT JOIN members m ON m.id = l.member_id
            WHERE c.title_id = ?
            ORDER BY CAST(c.inventory_no AS INTEGER), c.inventory_no");
    $st->execute([$titleId]);
    return $st->fetchAll();
}

// ------------------------------------------------------------------------------------------- loans

/** State of a loan row (or a copy row joined with its open loan): available, reserved, lent or overdue. */
function loan_state(array $row): string
{
    $status = $row['loan_status'] ?? $row['status'] ?? null;
    return match ($status) {
        'reserved' => 'reserved',
        'lent'     => $row['due_at'] < date('Y-m-d') ? 'overdue' : 'lent',
        null       => 'available',
        default    => (string)$status,
    };
}

const LOAN_STATES = [
    'available' => 'Available', 'reserved' => 'Reserved', 'lent' => 'Lent', 'overdue' => 'Overdue',
    'returned' => 'Returned', 'cancelled' => 'Cancelled', 'expired' => 'Expired',
];

function loan_state_badge(string $state): string
{
    return '<span class="badge badge-' . e($state) . '">' . e(t(LOAN_STATES[$state] ?? $state)) . '</span>';
}

/** A loan with copy, title and member data. */
function find_loan(int $id): ?array
{
    $st = db()->prepare('SELECT l.*, c.inventory_no, c.title_id, t.title, t.subtitle, m.first_name, m.last_name, m.email,
                m.anonymised_at
            FROM loans l
            JOIN copies c ON c.id = l.copy_id
            JOIN titles t ON t.id = c.title_id
            LEFT JOIN members m ON m.id = l.member_id
            WHERE l.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Book label for the change log and mails: "Title (no. 12)". */
function loan_book_label(array $loan): string
{
    return title_label($loan) . ' (' . t('no. {no}', ['no' => $loan['inventory_no']]) . ')';
}

/** Members who may borrow: not former, not anonymised, not in the recycle bin. */
function member_can_borrow(array $member): bool
{
    return $member['status'] !== 'former' && !$member['anonymised_at'] && !$member['deleted_at'];
}

function member_open_loans(int $memberId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM loans WHERE member_id = ? AND ' . OPEN_LOAN_SQL);
    $st->execute([$memberId]);
    return (int)$st->fetchColumn();
}

/** Why $member can't borrow (another copy of) a title right now – or null if they can. */
function borrow_problem(array $member, int $titleId): ?string
{
    if (!member_can_borrow($member)) {
        return t('Former members cannot borrow books.');
    }
    if (member_open_loans((int)$member['id']) >= lending_setting('max_loans')) {
        return t('The limit of {max} books (borrowed and reserved) has been reached.', ['max' => lending_setting('max_loans')]);
    }
    $st = db()->prepare('SELECT 1 FROM loans l JOIN copies c ON c.id = l.copy_id WHERE c.title_id = ? AND l.member_id = ? AND l.' . OPEN_LOAN_SQL);
    $st->execute([$titleId, $member['id']]);
    if ($st->fetchColumn()) {
        return t('This book is already reserved for or borrowed by this member.');
    }
    return null;
}

function due_date(): string
{
    return date('Y-m-d', strtotime('+' . lending_setting('loan_days') . ' days'));
}

/**
 * Reserve any available copy of a title for a member (online, by the member). Returns the loan id or an error message.
 * Runs in a write transaction, so two members can't get the same copy.
 */
function reserve_title(array $member, array $title): int|string
{
    $db = db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        if ($problem = borrow_problem($member, (int)$title['id'])) {
            $db->exec('ROLLBACK');
            return $problem;
        }
        $st = $db->prepare('SELECT c.* FROM copies c WHERE c.title_id = ?
            AND NOT EXISTS (SELECT 1 FROM loans l WHERE l.copy_id = c.id AND l.' . OPEN_LOAN_SQL . ')
            ORDER BY CAST(c.inventory_no AS INTEGER) LIMIT 1');
        $st->execute([$title['id']]);
        $copy = $st->fetch();
        if (!$copy) {
            $db->exec('ROLLBACK');
            return t('Sorry, no copy of this book is available at the moment.');
        }
        $pickup = date('Y-m-d', strtotime('+' . lending_setting('pickup_days') . ' days'));
        $db->prepare("INSERT INTO loans (copy_id, member_id, status, reserved_at, pickup_until, created_at) VALUES (?, ?, 'reserved', ?, ?, ?)")
            ->execute([$copy['id'], $member['id'], now(), $pickup, now()]);
        $loanId = (int)$db->lastInsertId();
        $db->exec('COMMIT');
    } catch (Throwable $ex) {
        $db->exec('ROLLBACK');
        throw $ex;
    }
    $loan = find_loan($loanId);
    audit('loan.reserved', 'member', (int)$member['id'], member_name($member), ['book' => loan_book_label($loan), 'pickup_until' => $pickup]);
    notify_member($member, t('Reservation confirmed: {title}', ['title' => title_label($title)]), [
        'title' => t('Reservation confirmed'),
        'lines' => [t('you have reserved "{title}". Please pick it up by {date}; after that the reservation expires.',
            ['title' => title_label($title), 'date' => format_date($pickup)])],
    ]);
    return $loanId;
}

/**
 * Lend a copy at the counter. If the copy is reserved for this member, the reservation is handed over;
 * otherwise the copy must be available. Returns true or an error message.
 */
function lend_copy(array $copy, array $member): true|string
{
    $db = db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $st = $db->prepare('SELECT * FROM loans WHERE copy_id = ? AND ' . OPEN_LOAN_SQL);
        $st->execute([$copy['id']]);
        $open = $st->fetch();
        if ($open && !($open['status'] === 'reserved' && (int)$open['member_id'] === (int)$member['id'])) {
            $db->exec('ROLLBACK');
            return t('This copy is not available.');
        }
        if (!$open && ($problem = borrow_problem($member, (int)$copy['title_id']))) {
            $db->exec('ROLLBACK');
            return $problem;
        }
        $due = due_date();
        if ($open) {
            $db->prepare("UPDATE loans SET status = 'lent', lent_at = ?, due_at = ? WHERE id = ?")->execute([now(), $due, $open['id']]);
            $loanId = (int)$open['id'];
        } else {
            $db->prepare("INSERT INTO loans (copy_id, member_id, status, lent_at, due_at, created_at) VALUES (?, ?, 'lent', ?, ?, ?)")
                ->execute([$copy['id'], $member['id'], now(), $due, now()]);
            $loanId = (int)$db->lastInsertId();
        }
        $db->exec('COMMIT');
    } catch (Throwable $ex) {
        $db->exec('ROLLBACK');
        throw $ex;
    }
    audit('loan.lent', 'member', (int)$member['id'], member_name($member), ['book' => loan_book_label(find_loan($loanId)), 'due_at' => $due]);
    return true;
}

/** Reserved → lent (the member picked up the book). */
function hand_over(array $loan): bool
{
    $due = due_date();
    $st = db()->prepare("UPDATE loans SET status = 'lent', lent_at = ?, due_at = ? WHERE id = ? AND status = 'reserved'");
    $st->execute([now(), $due, $loan['id']]);
    if ($st->rowCount() === 0) {
        return false;
    }
    audit('loan.lent', 'member', (int)$loan['member_id'] ?: null, loan_member_label($loan), ['book' => loan_book_label($loan), 'due_at' => $due]);
    return true;
}

function return_loan(array $loan): bool
{
    $st = db()->prepare("UPDATE loans SET status = 'returned', returned_at = ? WHERE id = ? AND status = 'lent'");
    $st->execute([now(), $loan['id']]);
    if ($st->rowCount() === 0) {
        return false;
    }
    audit('loan.returned', 'member', (int)$loan['member_id'] ?: null, loan_member_label($loan), ['book' => loan_book_label($loan)]);
    return true;
}

/** Cancel a reservation ($status 'cancelled'), or let it expire ('expired', by the system). */
function cancel_reservation(array $loan, string $status = 'cancelled', ?array $by = null): bool
{
    $st = db()->prepare("UPDATE loans SET status = ? WHERE id = ? AND status = 'reserved'");
    $st->execute([$status, $loan['id']]);
    if ($st->rowCount() === 0) {
        return false;
    }
    audit($status === 'expired' ? 'loan.expired' : 'loan.cancelled', 'member', (int)$loan['member_id'] ?: null,
        loan_member_label($loan), ['book' => loan_book_label($loan)], $by);
    return true;
}

/** Extend a loan by one loan period (counted from today or the due date, whichever is later). */
function extend_loan(array $loan): ?string
{
    $base = max(date('Y-m-d'), (string)$loan['due_at']);
    $due = date('Y-m-d', strtotime($base . ' +' . lending_setting('loan_days') . ' days'));
    $st = db()->prepare("UPDATE loans SET due_at = ?, reminder_sent_at = NULL, overdue_sent_at = NULL WHERE id = ? AND status = 'lent'");
    $st->execute([$due, $loan['id']]);
    if ($st->rowCount() === 0) {
        return null;
    }
    audit('loan.extended', 'member', (int)$loan['member_id'] ?: null, loan_member_label($loan),
        ['book' => loan_book_label($loan), 'due_at' => [(string)$loan['due_at'], $due]]);
    return $due;
}

function loan_member_label(array $loan): ?string
{
    if (!$loan['member_id']) {
        return null;
    }
    return $loan['anonymised_at'] ? null : trim($loan['first_name'] . ' ' . $loan['last_name']);
}

/** Cancel all open reservations of a member (account removed, member deleted or anonymised). */
function cancel_member_reservations(int $memberId, ?array $by = null): void
{
    $st = db()->prepare("SELECT id FROM loans WHERE member_id = ? AND status = 'reserved'");
    $st->execute([$memberId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        cancel_reservation(find_loan((int)$id), 'cancelled', $by);
    }
}

/** Number of books a member currently has (lent, not returned). */
function member_lent_count(int $memberId): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM loans WHERE member_id = ? AND status = 'lent'");
    $st->execute([$memberId]);
    return (int)$st->fetchColumn();
}

/** Loans of a member, newest first. $open: only reserved/lent, otherwise only closed ones. */
function member_loans(int $memberId, bool $open, int $limit = 50): array
{
    $st = db()->prepare('SELECT l.*, c.inventory_no, c.title_id, t.title, t.subtitle, t.authors, t.cover
            FROM loans l JOIN copies c ON c.id = l.copy_id JOIN titles t ON t.id = c.title_id
            WHERE l.member_id = ? AND ' . ($open ? 'l.' . OPEN_LOAN_SQL : 'NOT l.' . OPEN_LOAN_SQL) . '
            ORDER BY ' . ($open ? "l.status = 'reserved' DESC, COALESCE(l.due_at, l.pickup_until)" : 'l.id DESC') . '
            LIMIT ' . (int)$limit);
    $st->execute([$memberId]);
    return $st->fetchAll();
}

/** Detach a member from their closed loans (anonymisation): statistics stay, the reading history goes. */
function detach_member_history(int $memberId): void
{
    db()->prepare('UPDATE loans SET member_id = NULL WHERE member_id = ? AND NOT ' . OPEN_LOAN_SQL)->execute([$memberId]);
}

// ------------------------------------------------------------------------------------------- mails

/** Send a mail to a member (if they have an address). Failures are logged, never shown – returns success. */
function notify_member(array $member, string $subject, array $content): bool
{
    if (!valid_email((string)$member['email'])) {
        return false;
    }
    try {
        send_mail($member['email'], $subject, $content + ['greeting' => t('Hello {name},', ['name' => $member['first_name']])]);
        return true;
    } catch (Throwable $ex) {
        log_error('Sending mail to member #' . $member['id'] . ' failed', $ex);
        return false;
    }
}

/**
 * Housekeeping for lending (called from run_maintenance()): expire reservations that weren't picked up,
 * send due-date reminders and overdue notices, detach old history from members.
 */
function lending_maintenance(array $system): void
{
    $db = db();
    $today = date('Y-m-d');

    // E-mail to the borrower of $loan. A run sends at most MAINTENANCE_MAX_MAILS and stops after
    // MAINTENANCE_MAX_MAIL_FAILURES failures (mail server down?) – the rest follow with the next run, an hour later.
    $sent = $failed = 0;
    $mail = function (array $loan, string $subject, array $content) use (&$sent, &$failed): bool {
        $member = $loan['member_id'] ? find_member((int)$loan['member_id']) : null;
        if (!$member || !valid_email((string)$member['email'])
            || $sent + $failed >= MAINTENANCE_MAX_MAILS || $failed >= MAINTENANCE_MAX_MAIL_FAILURES) {
            return false;
        }
        $ok = notify_member($member, $subject, $content);
        $ok ? $sent++ : $failed++;
        return $ok;
    };

    // 1. Reservations not picked up in time
    $st = $db->prepare("SELECT id FROM loans WHERE status = 'reserved' AND pickup_until < ?");
    $st->execute([$today]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        cancel_reservation(find_loan((int)$id), 'expired', $system);
    }

    // 2. Reminder shortly before the due date (once per loan period)
    $days = lending_setting('reminder_days');
    if ($days > 0) {
        $st = $db->prepare("SELECT id FROM loans WHERE status = 'lent' AND reminder_sent_at IS NULL AND due_at >= ? AND due_at <= ?");
        $st->execute([$today, date('Y-m-d', strtotime("+$days days"))]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $loan = find_loan((int)$id);
            if ($mail($loan, t('Reminder: "{title}" is due on {date}', ['title' => title_label($loan), 'date' => format_date($loan['due_at'])]), [
                'title' => t('Return reminder'),
                'lines' => [t('this is a friendly reminder that "{title}" is due back on {date}.', ['title' => title_label($loan), 'date' => format_date($loan['due_at'])])],
                'note'  => t('If you have already returned the book, you can ignore this e-mail.'),
            ])) {
                $db->prepare('UPDATE loans SET reminder_sent_at = ? WHERE id = ?')->execute([now(), $id]);
            }
        }
    }

    // 3. Overdue notice (once per loan period)
    $st = $db->prepare("SELECT id FROM loans WHERE status = 'lent' AND overdue_sent_at IS NULL AND due_at < ?");
    $st->execute([$today]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $loan = find_loan((int)$id);
        if ($mail($loan, t('Overdue: "{title}"', ['title' => title_label($loan)]), [
            'title' => t('Book overdue'),
            'lines' => [t('"{title}" was due back on {date}. Please return it as soon as possible.', ['title' => title_label($loan), 'date' => format_date($loan['due_at'])])],
            'note'  => t('If you have already returned the book, you can ignore this e-mail.'),
        ])) {
            $db->prepare('UPDATE loans SET overdue_sent_at = ? WHERE id = ?')->execute([now(), $id]);
        }
    }

    // 4. Old lending history: keep the numbers, forget who borrowed what – in the loans and in the change log,
    //    whose lending entries name the member and the book
    $cutoff = date('Y-m-d H:i:s', strtotime('-' . LOAN_HISTORY_DAYS . ' days'));
    $db->prepare('UPDATE loans SET member_id = NULL WHERE member_id IS NOT NULL AND NOT ' . OPEN_LOAN_SQL . ' AND COALESCE(returned_at, created_at) < ?')
        ->execute([$cutoff]);
    $db->prepare("DELETE FROM audit_log WHERE action LIKE 'loan.%' AND created_at < ?")->execute([$cutoff]);
}
