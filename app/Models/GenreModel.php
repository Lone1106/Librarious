<?php

declare(strict_types=1);

namespace App\Models;

use App\Libraries\GenreStyle;
use App\Libraries\Text;
use CodeIgniter\Model;

/**
 * Genres: the list books pick their genre from (book form) – members browse by it on their start page, where each genre
 * is a tile with its own icon and colour (App\Libraries\GenreStyle).
 * titles.genre keeps the name, so renaming a genre moves its books along; deleting leaves them without a genre.
 */
class GenreModel extends Model
{
    protected $table         = 'genres';
    protected $returnType    = 'array';
    protected $allowedFields = ['name', 'icon', 'color', 'featured'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    /** At most this many genres are shown on the members' start page. */
    public const MAX_FEATURED = 7;

    /** Number of books of genre g (for select(…, false)). */
    private const BOOKS = '(SELECT COUNT(*) FROM titles t WHERE t.genre = genres.name) AS books';

    /** @var array<string, string>|null slug => name, see slugs() */
    private ?array $slugs = null;

    /**
     * Readable genre addresses (/books/science-fiction): slug => name, from the name – so renaming a genre changes its
     * address. Two names with the same slug ("Sci-Fi", "Sci Fi"): the first keeps it, the other is linked by name.
     *
     * @return array<string, string>
     */
    public function slugs(): array
    {
        if ($this->slugs === null) {
            $this->slugs = [];
            foreach ($this->names() as $name) {
                $slug = Text::slugify($name);
                if ($slug !== '' && ! isset($this->slugs[$slug])) {
                    $this->slugs[$slug] = $name;
                }
            }
        }

        return $this->slugs;
    }

    /** The slug of a genre for its address, or null if it has none of its own (see slugs()). */
    public function slugOf(string $name): ?string
    {
        $slug = Text::slugify($name);

        return ($this->slugs()[$slug] ?? null) === $name ? $slug : null;
    }

    /** The genre names, alphabetically. */
    public function names(): array
    {
        return $this->orderBy('name COLLATE ALPHA', '', false)->findColumn('name') ?? [];
    }

    /** The names of the genres chosen for the members' start page (Settings → Genres), alphabetically. */
    public function featured(): array
    {
        return $this->where('featured', 1)->orderBy('name COLLATE ALPHA', '', false)->findColumn('name') ?? [];
    }

    /**
     * The tiles for the members' start page: the chosen genres (name, icon, colour), alphabetically – also those without
     * books yet (their tile leads to an empty list).
     */
    public function featuredTiles(): array
    {
        return $this->select('name, icon, color')->where('featured', 1)->orderBy('name COLLATE ALPHA', '', false)->findAll();
    }

    /**
     * Choose the genres for the members' start page (all others are taken off it).
     *
     * @param list<int> $ids
     */
    public function setFeatured(array $ids): void
    {
        transaction(function () use ($ids): void {
            $this->builder()->update(['featured' => 0]);
            if ($ids !== []) {
                $this->builder()->whereIn('id', $ids)->update(['featured' => 1]);
            }
        });
    }

    /** All genres with their number of books, alphabetically. */
    public function withBookCounts(): array
    {
        return $this->select('genres.*, ' . self::BOOKS, false)->orderBy('name COLLATE ALPHA', '', false)->findAll();
    }

    public function findGenre(int $id): ?array
    {
        return $this->select('genres.*, ' . self::BOOKS, false)->find($id);
    }

    /** Is the name used by another genre than $exceptId? Case doesn't count. */
    public function nameTaken(string $name, int $exceptId = 0): bool
    {
        return $this->where('fold(name)', mb_strtolower($name))->where('id !=', $exceptId)->countAllResults() > 0;
    }

    /** Values for a new genre: the next colour in turn, and the icon "other" until one is chosen. */
    public function defaults(): array
    {
        return ['name' => '', 'icon' => 'other', 'color' => GenreStyle::colorInTurn($this->countAllResults())];
    }

    /**
     * Check a genre: name (single spaces, 1–60 characters, not taken – case doesn't count), an icon from GenreStyle and
     * a colour (#rrggbb). Returns [data, errors].
     */
    public function validateGenre(array $input, ?int $exceptId = null): array
    {
        $data = [
            'name'  => trim((string) preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? ''))),
            'icon'  => (string) ($input['icon'] ?? ''),
            'color' => strtolower((string) ($input['color'] ?? '')),
        ];
        $nameError  = t('Please enter a name (max. {max} characters).', ['max' => 60]);
        $validation = service('validation', null, false)->setRules([
            'name'  => 'required|max_length[60]|genre_unique[{id}]',
            'icon'  => 'required|in_list[' . GenreStyle::iconKeys() . ']',
            'color' => 'required|hex_color',
            'id'    => 'is_natural', // CodeIgniter validates placeholder values too
        ], [
            'name'  => ['required' => $nameError, 'max_length' => $nameError, 'genre_unique' => t('This genre already exists.')],
            'icon'  => ['required' => t('Please choose an icon.'), 'in_list' => t('Please choose an icon.')],
            'color' => ['required' => t('Please choose a colour.'), 'hex_color' => t('Please choose a colour.')],
        ]);
        $validation->run($data + ['id' => (string) ($exceptId ?? 0)]);

        return [$data, $validation->getErrors()];
    }

    /** Save a new genre (no $genre) or changes to one – a new name moves its books along. Returns the id. */
    public function saveGenre(array $data, ?array $genre = null): int
    {
        return transaction(function () use ($data, $genre): int {
            if (! $genre) {
                return (int) $this->insert($data);
            }
            if ($data['name'] !== $genre['name']) {
                $this->db->table('titles')->where('genre', $genre['name'])->update(['genre' => $data['name']]);
            }
            $this->update($genre['id'], $data);

            return (int) $genre['id'];
        });
    }

    /** Delete a genre – its books keep no genre. */
    public function remove(array $genre): void
    {
        transaction(function () use ($genre): void {
            $this->db->table('titles')->where('genre', $genre['name'])->update(['genre' => null]);
            $this->delete($genre['id']);
        });
    }
}
