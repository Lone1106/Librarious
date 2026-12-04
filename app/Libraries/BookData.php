<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Librarious;
use DOMDocument;
use DOMNode;
use DOMXPath;
use RuntimeException;

/**
 * Book data and covers from the German National Library (https://www.dnb.de), with Open Library
 * (https://openlibrary.org) as fallback for books the DNB doesn't know and as source for descriptions. Requests are made
 * by the server and only contain the ISBN or the title/author searched for – no visitor or member data leaves the
 * server. Covers are stored locally in public/uploads/covers/.
 * Each service can be switched off under Settings (SOURCES); a switched-off service is never contacted.
 */
final class BookData
{
    public const COVER_DIR       = FCPATH . 'uploads' . DIRECTORY_SEPARATOR . 'covers';
    public const MAX_COVER_BYTES = 3 * 1024 * 1024;
    public const COVER_TYPES     = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

    /** External book data services: key → [name, what it is used for]. Each can be switched off under Settings. */
    public const SOURCES = [
        'dnb'         => ['German National Library', 'Book data and publisher covers. Knows nearly every book published in Germany.'],
        'openlibrary' => ['Open Library', 'Book data, descriptions and covers. Better for books from abroad; also lists all editions of a book.'],
    ];

    /** Three-letter MARC language codes (as used by Open Library) → English names (translation keys). */
    public const LANGUAGES = [
        'eng' => 'English', 'ger' => 'German', 'fre' => 'French', 'spa' => 'Spanish', 'ita' => 'Italian',
        'dut' => 'Dutch', 'por' => 'Portuguese', 'swe' => 'Swedish', 'dan' => 'Danish', 'nor' => 'Norwegian',
        'fin' => 'Finnish', 'pol' => 'Polish', 'cze' => 'Czech', 'rus' => 'Russian', 'tur' => 'Turkish',
        'gre' => 'Greek', 'lat' => 'Latin', 'jpn' => 'Japanese', 'chi' => 'Chinese', 'ara' => 'Arabic',
    ];

    /**
     * Is the book data service $key (see SOURCES) switched on? Both are on unless switched off under Settings. A test
     * version (librarious.testMode) never contacts them: its sign-ins are public, so anyone could use it to flood them.
     */
    public static function sourceEnabled(string $key): bool
    {
        return ! config(Librarious::class)->testMode && setting('source_' . $key, '1') === '1';
    }

    /** Keys of the switched-on book data services, in order of preference. */
    public static function enabledSources(): array
    {
        return array_values(array_filter(array_keys(self::SOURCES), [self::class, 'sourceEnabled']));
    }

    /** Names of the switched-on services for texts, e.g. "German National Library, Open Library". */
    public static function sourcesLabel(): string
    {
        return implode(', ', array_map(static fn ($k) => t(self::SOURCES[$k][0]), self::enabledSources()));
    }

    // ------------------------------------------------------------------------------------------- ISBN

    /** Normalise an ISBN-10 or ISBN-13 (with or without hyphens/spaces) to ISBN-13. Null if invalid. */
    public static function normalizeIsbn(string $raw): ?string
    {
        $s = strtoupper((string) preg_replace('/[\s\-]/', '', $raw));
        if (preg_match('/^\d{9}[\dX]$/', $s)) {
            $sum = 0;
            for ($i = 0; $i < 10; $i++) {
                $sum += ($s[$i] === 'X' ? 10 : (int) $s[$i]) * (10 - $i);
            }
            if ($sum % 11 !== 0) {
                return null;
            }
            $s = '978' . substr($s, 0, 9);

            return $s . self::isbn13CheckDigit($s);
        }
        if (preg_match('/^97[89]\d{10}$/', $s)) {
            return self::isbn13CheckDigit(substr($s, 0, 12)) === $s[12] ? $s : null;
        }

        return null;
    }

    private static function isbn13CheckDigit(string $first12): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $first12[$i] * ($i % 2 ? 3 : 1);
        }

        return (string) ((10 - $sum % 10) % 10);
    }

    private static function languageName(string $code): string
    {
        return isset(self::LANGUAGES[$code]) ? t(self::LANGUAGES[$code]) : mb_substr($code, 0, 50);
    }

    // ------------------------------------------------------------------------------------------- HTTP

    /**
     * HTTPS GET with timeouts and a size limit. Returns [status code, body] or null if the request failed.
     * Uses cURL when available, otherwise PHP's stream wrapper (needs allow_url_fopen).
     *
     * @return array{int, string}|null
     */
    public static function httpGet(string $url, int $maxBytes): ?array
    {
        $ua = 'Librarious/1.0 (library management software)';
        if (function_exists('curl_init')) {
            $body = '';
            $ch   = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION  => true,
                CURLOPT_MAXREDIRS       => 3,
                CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT  => 5,
                CURLOPT_TIMEOUT         => 12,
                CURLOPT_USERAGENT       => $ua,
                CURLOPT_WRITEFUNCTION   => static function ($ch, string $chunk) use (&$body, $maxBytes): int {
                    if (strlen($body) + strlen($chunk) > $maxBytes) {
                        return 0; // abort: too large
                    }
                    $body .= $chunk;

                    return strlen($chunk);
                },
            ]);
            $ok     = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error  = curl_error($ch);
            if ($ok === false) {
                log_error('HTTP request failed: ' . $url . ' – ' . $error);

                return null;
            }

            return [$status, $body];
        }

        if (! ini_get('allow_url_fopen')) {
            log_error('HTTP request impossible: neither cURL nor allow_url_fopen is available.');

            return null;
        }
        $ctx = stream_context_create(['http' => [
            'timeout' => 12, 'user_agent' => $ua, 'follow_location' => 1, 'max_redirects' => 3, 'ignore_errors' => true,
        ]]);
        $h = @fopen($url, 'rb', false, $ctx);
        if (! $h) {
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
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m)) {
                $status = (int) $m[1]; // the last status line wins (after redirects)
            }
        }

        return [$status, $body];
    }

    // ------------------------------------------------------------------------------------------- Open Library

    /**
     * Look up a book by ISBN-13. Returns form data (see TitleModel::FIELDS) plus 'has_cover', or null if Open Library
     * doesn't know the ISBN. Throws RuntimeException if Open Library can't be reached.
     */
    public static function openLibraryLookup(string $isbn): ?array
    {
        if (! self::sourceEnabled('openlibrary')) {
            return null;
        }
        $res = self::httpGet('https://openlibrary.org/api/books?bibkeys=ISBN:' . $isbn . '&format=json&jscmd=data', 1024 * 1024);
        if (! $res || $res[0] !== 200) {
            throw new RuntimeException('Open Library lookup failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
        }
        $book = json_decode($res[1], true)['ISBN:' . $isbn] ?? null;
        if (! is_array($book) || trim((string) ($book['title'] ?? '')) === '') {
            return null;
        }
        $names = static function (mixed $list): string {
            $out = [];
            foreach (is_array($list) ? $list : [] as $item) {
                $name = trim((string) (is_array($item) ? ($item['name'] ?? '') : $item));
                if ($name !== '' && ! in_array($name, $out, true)) {
                    $out[] = $name;
                }
            }

            return implode(', ', $out);
        };
        $clip = static fn (mixed $v, int $max = 300) => mb_substr(trim((string) (is_scalar($v) ? $v : '')), 0, $max);

        $data = [
            'isbn'        => $isbn,
            'title'       => $clip($book['title']),
            'subtitle'    => $clip($book['subtitle'] ?? ''),
            'authors'     => $clip($names($book['authors'] ?? []) ?: ($book['by_statement'] ?? '')),
            'publisher'   => $clip($names($book['publishers'] ?? [])),
            'published'   => $clip($book['publish_date'] ?? '', 50),
            'pages'       => (int) ($book['number_of_pages'] ?? 0) > 0 ? (string) (int) $book['number_of_pages'] : '',
            'language'    => '',
            'description' => '',
            'has_cover'   => ! empty($book['cover']),
        ];

        // Language and description are only in the edition details – nice to have, so failures are ignored
        $res     = self::httpGet('https://openlibrary.org/api/books?bibkeys=ISBN:' . $isbn . '&format=json&jscmd=details', 1024 * 1024);
        $details = $res && $res[0] === 200 ? (json_decode($res[1], true)['ISBN:' . $isbn]['details'] ?? null) : null;
        if (is_array($details)) {
            $data['language']    = self::languageName(basename((string) ($details['languages'][0]['key'] ?? '')));
            $desc                = $details['description'] ?? '';
            $data['description'] = $clip(is_array($desc) ? ($desc['value'] ?? '') : $desc, 5000);
        }

        return $data;
    }

    /**
     * Search Open Library by title (and optionally author). Returns up to $limit candidates – one per work, using the
     * edition that best matches the UI language – each with title, subtitle, authors, publisher, published, language
     * and isbn ('' if the edition has none). Throws RuntimeException if Open Library can't be reached.
     */
    public static function openLibrarySearch(string $title, string $author = '', int $limit = 10): array
    {
        if (! self::sourceEnabled('openlibrary')) {
            return [];
        }
        // Any author term in the query makes Open Library drop the matching editions (and with them the ISBNs),
        // so we search by title only and filter by author here – fetching more works to filter from.
        $params = ['title' => $title, 'limit' => $author !== '' ? 50 : $limit, 'lang' => ui_lang(), 'fields' => implode(',', [
            'key', 'title', 'subtitle', 'author_name', 'first_publish_year',
            'editions', 'editions.title', 'editions.subtitle', 'editions.isbn', 'editions.publisher',
            'editions.publish_date', 'editions.language',
        ])];
        $res = self::httpGet('https://openlibrary.org/search.json?' . http_build_query($params), 2 * 1024 * 1024);
        if (! $res || $res[0] !== 200) {
            throw new RuntimeException('Open Library search failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
        }
        $clip  = static fn (mixed $v, int $max = 300) => mb_substr(trim((string) (is_scalar($v) ? $v : '')), 0, $max);
        $first = static fn (mixed $list) => is_array($list) ? ($list[0] ?? '') : $list;

        $out = [];
        foreach (json_decode($res[1], true)['docs'] ?? [] as $work) {
            $ed   = $work['editions']['docs'][0] ?? [];
            $isbn = '';
            foreach ((array) ($ed['isbn'] ?? []) as $raw) {
                if ($n = self::normalizeIsbn((string) $raw)) {
                    $isbn = $n;
                    break;
                }
            }
            $row = [
                'work'      => preg_match('#^/works/(OL\d+W)$#', (string) ($work['key'] ?? ''), $m) ? $m[1] : '',
                'isbn'      => $isbn,
                'title'     => $clip($ed['title'] ?? $work['title'] ?? ''),
                'subtitle'  => $clip($ed['subtitle'] ?? $work['subtitle'] ?? ''),
                'authors'   => $clip(implode(', ', array_unique(array_map('strval', (array) ($work['author_name'] ?? []))))),
                'publisher' => $clip($first($ed['publisher'] ?? ''), 200),
                'published' => $clip($first($ed['publish_date'] ?? '') ?: ($work['first_publish_year'] ?? ''), 50),
                'language'  => self::languageName((string) $first($ed['language'] ?? '')),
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
     * All editions of an Open Library work (ID like OL14871157W), in the same shape as openLibrarySearch() results.
     * Editions in the UI language come first, then those with an ISBN. The editions list has no author names, so the
     * caller passes them on from the search. Throws RuntimeException if Open Library can't be reached.
     */
    public static function openLibraryEditions(string $workId, string $authors = ''): array
    {
        if (! self::sourceEnabled('openlibrary')) {
            return [];
        }
        $res = self::httpGet('https://openlibrary.org/works/' . $workId . '/editions.json?limit=100', 2 * 1024 * 1024);
        if (! $res || $res[0] !== 200) {
            throw new RuntimeException('Open Library editions lookup failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
        }
        $clip   = static fn (mixed $v, int $max = 300) => mb_substr(trim((string) (is_scalar($v) ? $v : '')), 0, $max);
        $uiCode = ['en' => 'eng', 'de' => 'ger'][ui_lang()] ?? '';

        $out = [];
        foreach (json_decode($res[1], true)['entries'] ?? [] as $ed) {
            $isbn = '';
            foreach (array_merge((array) ($ed['isbn_13'] ?? []), (array) ($ed['isbn_10'] ?? [])) as $raw) {
                if ($n = self::normalizeIsbn((string) $raw)) {
                    $isbn = $n;
                    break;
                }
            }
            $code = basename((string) ($ed['languages'][0]['key'] ?? ''));
            $row  = [
                'work'      => $workId,
                'isbn'      => $isbn,
                'title'     => $clip($ed['title'] ?? ''),
                'subtitle'  => $clip($ed['subtitle'] ?? ''),
                'authors'   => $clip($authors),
                'publisher' => $clip(((array) ($ed['publishers'] ?? []))[0] ?? '', 200),
                'published' => $clip($ed['publish_date'] ?? '', 50),
                'language'  => self::languageName($code),
                '_rank'     => ($code === $uiCode ? 0 : 2) + ($isbn !== '' ? 0 : 1),
            ];
            if ($row['title'] !== '') {
                $out[] = $row;
            }
        }
        usort($out, static fn ($a, $b) => $a['_rank'] <=> $b['_rank']);

        return array_map(static fn ($r) => array_diff_key($r, ['_rank' => 1]), $out);
    }

    // ------------------------------------------------------------------------------------------- Deutsche Nationalbibliothek

    /**
     * Query the catalogue of the German National Library (DNB) – the primary source for book data; it covers nearly
     * every book published in Germany. $cql is a CQL query such as 'isbn=9783257229530'. Returns the parsed records
     * (see dnbRecord()). Throws RuntimeException if the DNB can't be reached.
     */
    private static function dnbQuery(string $cql, int $max): array
    {
        if (! self::sourceEnabled('dnb')) {
            return [];
        }
        $res = self::httpGet('https://services.dnb.de/sru/dnb?version=1.1&operation=searchRetrieve&recordSchema=MARC21-xml'
            . '&maximumRecords=' . $max . '&query=' . rawurlencode($cql), 4 * 1024 * 1024);
        if (! $res || $res[0] !== 200) {
            throw new RuntimeException('DNB request failed' . ($res ? ' (HTTP ' . $res[0] . ')' : ''));
        }
        $doc = new DOMDocument();
        if (! @$doc->loadXML($res[1], LIBXML_NONET)) {
            throw new RuntimeException('DNB request failed (invalid XML)');
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('m', 'http://www.loc.gov/MARC21/slim');
        $out = [];
        foreach ($xp->query('//m:record') as $rec) {
            if ($row = self::dnbRecord($xp, $rec)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * One MARC 21 record → title form data plus 'printed' (false for e-books, audiobooks …) and 'lang_code' (MARC
     * language code). Null if the record has no title.
     */
    private static function dnbRecord(DOMXPath $xp, DOMNode $rec): ?array
    {
        // All values of subfield $code in datafields $tag; MARC sort markers (U+0098/U+009C, as in "\u{98}Der\u{9C} …"),
        // brackets around inferred data ("[2025]") and trailing ISBD punctuation are removed.
        $sub = static function (string $tag, string $code) use ($xp, $rec): array {
            $out = [];
            foreach ($xp->query("m:datafield[@tag='{$tag}']/m:subfield[@code='{$code}']", $rec) as $node) {
                $v = str_replace(["\u{98}", "\u{9C}", '[', ']'], '', $node->textContent);
                $v = trim(rtrim(trim($v), ' /:;,.'));
                if ($v !== '' && ! in_array($v, $out, true)) {
                    $out[] = $v;
                }
            }

            return $out;
        };
        $clip = static fn (string $v, int $max = 300) => mb_substr($v, 0, $max);

        $title = implode(' ', $sub('245', 'a'));
        if ($title === '') {
            return null;
        }
        $isbn = '';
        foreach ($sub('020', 'a') as $raw) {
            if ($n = self::normalizeIsbn($raw)) {
                $isbn = $n;
                break;
            }
        }
        // Authors are stored as "Last, First" → "First Last"
        $authors = array_map(static fn ($n) => preg_match('/^([^,]+),\s*(.+)$/', $n, $m) ? "{$m[2]} {$m[1]}" : $n,
            array_merge($sub('100', 'a'), $sub('700', 'a')));
        $code = $sub('041', 'a')[0] ?? '';
        preg_match('/(\d+)\s*S\b/', $sub('300', 'a')[0] ?? '', $pages);
        $c007   = $xp->query("m:controlfield[@tag='007']", $rec)->item(0);
        $leader = $xp->query('m:leader', $rec)->item(0);
        $type   = $leader ? substr($leader->textContent, 6, 1) : 'a'; // a/t: text, i/j: sound recording, …

        return [
            'isbn'        => $isbn,
            'title'       => $clip($title),
            'subtitle'    => $clip($sub('245', 'b')[0] ?? ''),
            'authors'     => $clip(implode(', ', $authors)),
            'publisher'   => $clip(($sub('264', 'b') ?: $sub('260', 'b'))[0] ?? '', 200),
            'published'   => $clip(($sub('264', 'c') ?: $sub('260', 'c'))[0] ?? '', 50),
            'pages'       => isset($pages[1]) && (int) $pages[1] > 0 ? (string) (int) $pages[1] : '',
            'language'    => self::languageName($code),
            'description' => '',
            'printed'     => in_array($type, ['a', 't'], true) && ! ($c007 && str_starts_with($c007->textContent, 'c')),
            'lang_code'   => $code,
        ];
    }

    /** Look up a book by ISBN-13 in the DNB. Same return value as openLibraryLookup(). */
    public static function dnbLookup(string $isbn): ?array
    {
        $row = self::dnbQuery('isbn=' . $isbn, 1)[0] ?? null;
        if (! $row) {
            return null;
        }
        $row['isbn']      = $isbn;
        $row['has_cover'] = true; // unknown until fetched – fetchCover() also asks the DNB

        return array_diff_key($row, ['printed' => 1, 'lang_code' => 1]);
    }

    /**
     * Search the DNB by title (and optionally author). Returns up to $limit printed editions, in the same shape as
     * openLibrarySearch() results ('work' is always ''). The DNB also matches translations and books about the title,
     * so editions with exactly the searched title come first, then those whose title contains all search words; within
     * that, editions in the UI language and with an ISBN first, otherwise newest first, as the DNB sorts them.
     */
    public static function dnbSearch(string $title, string $author = '', int $limit = 20): array
    {
        $words = static fn (string $s) => array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)));
        $cql   = implode(' and ', array_map(static fn ($w) => 'tit="' . $w . '"', $words($title)));
        foreach ($words($author) as $w) {
            $cql .= ' and per="' . $w . '"';
        }
        if ($cql === '' || str_starts_with($cql, ' and')) {
            return [];
        }
        $uiCode = ['en' => 'eng', 'de' => 'ger'][ui_lang()] ?? '';
        $wanted = $words($title);

        $rows = [];
        foreach (self::dnbQuery($cql, 100) as $i => $r) {
            if (! $r['printed']) {
                continue;
            }
            // 0: same title, 4: title contains all search words, 8: neither (translation, book about it …)
            $own    = array_values($words($r['title']));
            $match  = $own === array_values($wanted) ? 0 : (array_diff($wanted, $own) ? 8 : 4);
            $rank   = $match + ($r['lang_code'] === $uiCode ? 0 : 2) + ($r['isbn'] !== '' ? 0 : 1);
            $rows[] = [$rank, $i, ['work' => ''] + array_diff_key($r, ['printed' => 1, 'lang_code' => 1, 'pages' => 1, 'description' => 1])];
        }
        usort($rows, static fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_column(array_slice($rows, 0, $limit), 2);
    }

    // ------------------------------------------------------------------------------------------- covers

    /**
     * Download the cover for an ISBN into public/uploads/covers/ – from the DNB (publisher covers via MVB), otherwise from
     * Open Library (only the switched-on services). Returns the file name or null.
     */
    public static function fetchCover(string $isbn): ?string
    {
        $urls = [
            'dnb'         => 'https://portal.dnb.de/opac/mvb/cover?isbn=' . $isbn,
            'openlibrary' => 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false',
        ];
        $info = false;
        $res  = null;
        foreach (array_intersect_key($urls, array_flip(self::enabledSources())) as $url) {
            $res  = self::httpGet($url, self::MAX_COVER_BYTES);
            $info = $res && $res[0] === 200 && $res[1] !== '' ? @getimagesizefromstring($res[1]) : false;
            if ($info && isset(self::COVER_TYPES[$info[2]]) && $info[0] >= 20 && $info[1] >= 20) {
                break; // an image, and not a 1×1 placeholder
            }
            $info = false;
        }
        if (! $info) {
            return null;
        }
        if (! is_dir(self::COVER_DIR) && ! @mkdir(self::COVER_DIR, 0775, true) && ! is_dir(self::COVER_DIR)) {
            log_error('Cannot create the cover folder ' . self::COVER_DIR);

            return null;
        }
        $name = 'cover-' . bin2hex(random_bytes(8)) . '.' . self::COVER_TYPES[$info[2]];
        if (file_put_contents(self::COVER_DIR . DIRECTORY_SEPARATOR . $name, $res[1]) === false) {
            log_error('Cannot write cover file ' . $name);

            return null;
        }
        @chmod(self::COVER_DIR . DIRECTORY_SEPARATOR . $name, 0644);

        return $name;
    }

    public static function deleteCover(?string $name): void
    {
        $name = basename((string) $name);
        if ($name !== '' && is_file(self::COVER_DIR . DIRECTORY_SEPARATOR . $name)) {
            @unlink(self::COVER_DIR . DIRECTORY_SEPARATOR . $name);
        }
    }

    /** Address of a title's cover, or null if it has none. */
    public static function coverUrl(array $title): ?string
    {
        $name = basename((string) ($title['cover'] ?? ''));

        return $name !== '' && is_file(self::COVER_DIR . DIRECTORY_SEPARATOR . $name)
            ? base_url('uploads/covers/' . rawurlencode($name))
            : null;
    }
}
