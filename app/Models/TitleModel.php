<?php

declare(strict_types=1);

namespace App\Models;

use App\Libraries\BookData;
use App\Libraries\Text;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;

/**
 * Titles: bibliographic data, at most one per ISBN. The physical items are copies (CopyModel), lent via loans (LoanModel).
 * Each title has a readable address (/book/die-vermessung-der-welt) from its slug.
 */
class TitleModel extends Model
{
    protected $table         = 'titles';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['isbn', 'title', 'subtitle', 'authors', 'genre', 'publisher', 'published', 'pages', 'language', 'description'];

    /** Title form fields (labels in English = translation keys). */
    public const FIELDS = [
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

    /** Maximum lengths of the text fields. */
    private const LIMITS = ['title' => 300, 'subtitle' => 300, 'authors' => 300, 'genre' => 60, 'publisher' => 200, 'published' => 50, 'language' => 50, 'description' => 5000];

    /** @var array<int, string>|null slugs by id, see slug() */
    private ?array $slugs = null;

    /** Title form fields with labels/help translated into the current language. */
    public static function fields(): array
    {
        $fields = self::FIELDS;
        foreach ($fields as &$field) {
            $field['label'] = t($field['label']);
            if (isset($field['help'])) {
                $field['help'] = t($field['help']);
            }
        }

        return $fields;
    }

    /** "Title: Subtitle" */
    public static function label(array $t): string
    {
        return trim((string) $t['title']) . (($t['subtitle'] ?? '') ? ': ' . $t['subtitle'] : '');
    }

    /** SQL columns with the number of copies and available copies of title t (for select(…, false)). */
    public static function countColumns(): string
    {
        return '(SELECT COUNT(*) FROM copies c WHERE c.title_id = t.id) AS copies_total,
            (SELECT COUNT(*) FROM copies c WHERE c.title_id = t.id
                AND NOT EXISTS (SELECT 1 FROM loans l WHERE l.copy_id = c.id AND l.' . LoanModel::OPEN_SQL . ')) AS copies_available';
    }

    /** Titles with their copy counts (alias t). */
    private function withCounts(): BaseBuilder
    {
        return $this->db->table('titles t')->select('t.*, ' . self::countColumns(), false);
    }

    // ------------------------------------------------------------------------------------------- finding

    public function findTitle(int $id): ?array
    {
        return $this->find($id);
    }

    public function findByIsbn(string $isbn): ?array
    {
        return $this->where('isbn', $isbn)->first();
    }

    public function findBySlug(string $slug): ?array
    {
        return $this->where('slug', $slug)->first();
    }

    /** The book an address names: a slug, or a number (older links). */
    public function findByReference(?string $ref): ?array
    {
        if ($ref === null || $ref === '') {
            return null;
        }

        return ctype_digit($ref) ? $this->findTitle((int) $ref) : $this->findBySlug($ref);
    }

    /** Titles whose ISBN or one of whose copies' inventory numbers matches (scanned into the search). */
    public function idsByCode(string $isbn, string $inventoryNo): array
    {
        $byIsbn = $isbn !== '' ? $this->where('isbn', $isbn)->findColumn('id') ?? [] : [];
        $byCopy = $this->db->table('copies')->select('title_id')->where('inventory_no', $inventoryNo)->get()->getResultArray();

        return array_values(array_unique([...$byIsbn, ...array_column($byCopy, 'title_id')]));
    }

    /** All genres in use with their number of titles, most used first. */
    public function genresInUse(): array
    {
        $rows = $this->select('genre, COUNT(*) AS n')->where('genre IS NOT NULL')->where('genre !=', '')
            ->groupBy('genre')->orderBy('n', 'DESC')->orderBy('genre COLLATE ALPHA', '', false)->findAll();

        return array_column($rows, 'n', 'genre');
    }

    public function total(): int
    {
        return $this->countAllResults();
    }

    // ------------------------------------------------------------------------------------------- catalogue

    /** The catalogue for a search/filter: titles with copy counts, as a query to count and page through. */
    public function catalogue(string $q, string $genre, bool $availableOnly): BaseBuilder
    {
        $titles = $this->withCounts();
        if ($q !== '') {
            $search = mb_strtolower($q);
            $titles->groupStart();
            foreach (['t.title', 't.subtitle', 't.authors', 't.isbn', 't.publisher', 't.genre'] as $i => $column) {
                $i === 0 ? $titles->like("fold({$column})", $search) : $titles->orLike("fold({$column})", $search);
            }
            $titles->groupEnd();
        }
        if ($genre !== '') {
            $titles->where('t.genre', $genre);
        }
        $catalogue = $this->db->newQuery()->fromSubquery($titles, 'catalogue');

        return $availableOnly ? $catalogue->where('copies_available >', 0) : $catalogue;
    }

    /** One page of the catalogue (count it first with countAllResults(false)). */
    public function cataloguePage(BaseBuilder $catalogue, bool $newestFirst, int $limit, int $offset): array
    {
        $newestFirst ? $catalogue->orderBy('id', 'DESC') : $catalogue->orderBy('title COLLATE ALPHA, subtitle COLLATE ALPHA', '', false);

        return $catalogue->limit($limit, $offset)->get()->getResultArray();
    }

    /** The newest titles with copy counts. */
    public function newest(int $limit): array
    {
        return $this->withCounts()->orderBy('t.id', 'DESC')->limit($limit)->get()->getResultArray();
    }

    /** Random titles with an available copy. */
    public function availableRandom(int $limit): array
    {
        return $this->db->newQuery()->fromSubquery($this->withCounts(), 'catalogue')->where('copies_available >', 0)
            ->orderBy('id', 'RANDOM')->limit($limit)->get()->getResultArray();
    }

    /** Other titles by the same authors. */
    public function sameAuthor(array $title, int $limit): array
    {
        return $this->withCounts()->where('t.authors', $title['authors'])->where('t.id !=', $title['id'])
            ->orderBy('t.title COLLATE ALPHA', '', false)->limit($limit)->get()->getResultArray();
    }

    /** Random titles of the same genre by other authors. */
    public function sameGenre(array $title, int $limit): array
    {
        return $this->withCounts()->where('t.genre', $title['genre'])->where('t.id !=', $title['id'])
            ->where("COALESCE(t.authors, '') !=", (string) $title['authors'])
            ->orderBy('t.id', 'RANDOM')->limit($limit)->get()->getResultArray();
    }

    // ------------------------------------------------------------------------------------------- slugs

    /**
     * Slug for a book: from its title; "-2", "-3" … if another book has it already ($taken). Never only digits –
     * /book/1984 would be read as an id – so "1984" becomes "1984-george-orwell" (or "1984-book").
     */
    public static function slugFor(array $title, callable $taken): string
    {
        $base = Text::slugify((string) $title['title']) ?: 'book';
        if (ctype_digit($base)) {
            $base = trim(substr($base . '-' . (Text::slugify((string) ($title['authors'] ?? '')) ?: 'book'), 0, 80), '-');
        }
        $slug = $base;
        for ($n = 2; $taken($slug); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }

    /** Slug of a book by id (all loaded at once – lists link many books). */
    public function slug(int $id): ?string
    {
        $this->slugs ??= array_column($this->select('id, slug')->findAll(), 'slug', 'id');

        return $this->slugs[$id] ?? null;
    }

    /** Give a book the slug of its (new) title – only if the title changed, so its address stays the same otherwise. */
    public function updateSlug(int $id): void
    {
        $title = $this->findTitle($id);
        if (! $title) {
            return;
        }
        $base = self::slugFor($title, static fn () => false); // the slug without a "-2" suffix
        if ($title['slug'] !== null && preg_match('/^' . preg_quote($base, '/') . '(-\d+)?$/', $title['slug'])) {
            return;
        }
        $slug = self::slugFor($title, fn (string $s): bool => $this->where('slug', $s)->where('id !=', $id)->countAllResults() > 0);
        $this->builder()->where('id', $id)->update(['slug' => $slug]);
        $this->slugs = null;
    }

    // ------------------------------------------------------------------------------------------- saving

    /** Validate title data with CodeIgniter's Validation. Returns [data, errors]. */
    public function validateTitle(array $input, ?int $id = null): array
    {
        $data = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $data[$key] = trim((string) ($input[$key] ?? ''));
        }
        $rules    = [];
        $messages = [];
        foreach (self::LIMITS as $key => $max) {
            $rules[$key]    = ['permit_empty', "max_length[{$max}]"];
            $messages[$key] = ['max_length' => t('Please enter at most {max} characters.', ['max' => $max])];
        }
        $rules['title'][0]                   = 'required';
        $messages['title']['required']       = t('Please enter a title.');
        $rules['genre'][]                    = 'genre_exists';
        $messages['genre']['genre_exists']   = t('Invalid selection.');
        $rules['isbn']                       = ['permit_empty', 'valid_isbn', 'isbn_unique[{id}]'];
        $rules['id']                         = 'is_natural'; // CodeIgniter validates placeholder values too
        $messages['isbn']['valid_isbn']      = t('This is not a valid ISBN.');
        $rules['pages']                      = ['permit_empty', 'is_natural_no_zero', 'less_than_equal_to[100000]'];
        $messages['pages']                   = array_fill_keys(['is_natural_no_zero', 'less_than_equal_to'], t('Please enter a whole number.'));

        $validation = service('validation', null, false)->setRules($rules, $messages);
        $validation->run($data + ['id' => (string) ($id ?? 0)]);
        $errors = $validation->getErrors();
        if ($data['isbn'] !== '' && ! isset($errors['isbn'])) {
            $data['isbn'] = (string) BookData::normalizeIsbn($data['isbn']);
        }

        return [$data, $errors];
    }

    public function saveTitle(array $data, ?int $id = null): int
    {
        $row = [];
        foreach (array_keys(self::FIELDS) as $key) {
            $row[$key] = ($data[$key] ?? '') === '' ? null : $data[$key];
        }
        if ($id) {
            $this->update($id, $row);
        } else {
            $id = (int) $this->insert($row);
        }
        $this->updateSlug($id);

        return $id;
    }

    public function setCover(int $id, ?string $cover): void
    {
        $old = $this->findTitle($id)['cover'] ?? null;
        $this->builder()->where('id', $id)->update(['cover' => $cover]);
        if ($old && $old !== $cover) {
            BookData::deleteCover($old);
        }
    }

    public function openLoans(int $titleId): int
    {
        return $this->db->table('loans l')->join('copies c', 'c.id = l.copy_id')
            ->where('c.title_id', $titleId)->whereIn('l.status', LoanModel::OPEN_STATUSES)->countAllResults();
    }

    /**
     * Delete a title with all copies and their loan history – not while a copy is reserved or lent (returns false then).
     * Check and delete run in one write transaction, so no reservation can slip in between and be deleted with it.
     */
    public function deleteTitle(array $title): bool
    {
        $deleted = transaction(function () use ($title): bool {
            if ($this->openLoans((int) $title['id']) > 0) {
                return false;
            }
            $this->delete($title['id']);
            audit('book.deleted', 'book', (int) $title['id'], self::label($title));

            return true;
        });
        if ($deleted) {
            BookData::deleteCover($title['cover']);
        }

        return $deleted;
    }
}
