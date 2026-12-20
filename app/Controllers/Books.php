<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\BookData;
use App\Models\GenreModel;
use App\Models\LoanModel;
use App\Models\TitleModel;

/** Catalogue: all titles with availability. Staff get a grid with filters, members the reader front end. */
class Books extends BaseController
{
    // Books per page: full rows in each grid at desktop width – staff 5 columns, members 6
    private const PER_PAGE        = 25;
    private const READER_PER_PAGE = 24;

    /** The catalogue, optionally of one genre ($genreSlug: /books/jugendbuch). */
    public function index(?string $genreSlug = null)
    {
        $titles       = model(TitleModel::class);
        $q            = mb_substr(query('q'), 0, 100);
        $availability = query('availability') === 'available' ? 'available' : '';
        $sort         = query('sort') === 'new' ? 'new' : 'title';
        if ($genreSlug !== null) {
            $genre = model(GenreModel::class)->slugs()[$genreSlug] ?? null;
            if ($genre === null) { // e.g. renamed since the link was made
                flash('error', t('Genre not found.'));

                return $this->redirectTo('books');
            }
        } else {
            $genre = mb_substr(query('genre'), 0, 60);
            // Older links and the staff filter form (?genre=Jugendbuch) → the genre's own address, other filters kept
            if ($genre !== '' && model(GenreModel::class)->slugOf($genre) !== null) {
                $params = array_filter(array_map(static fn ($v) => is_string($v) ? $v : '', (array) $this->request->getGet()), 'strlen');

                return redirect()->to(url('books', $params), 301)->withCookies();
            }
        }

        // Scanned or typed an ISBN / inventory number → go straight to the book
        if ($q !== '') {
            $hits = $titles->idsByCode(BookData::normalizeIsbn($q) ?? '', $q);
            if (count($hits) === 1) {
                return $this->redirectTo('book', ['id' => $hits[0]]);
            }
        }

        $catalogue = $titles->catalogue($q, $genre, $availability === 'available');
        $total     = $catalogue->countAllResults(false);
        $perPage   = reader_mode() ? self::READER_PER_PAGE : self::PER_PAGE;
        $pages  = max(1, (int) ceil($total / $perPage));
        $page   = min($pages, max(1, (int) query('page')));
        $data   = [
            'q'            => $q,
            'availability' => $availability,
            'sort'         => $sort,
            'genre'        => $genre,
            'genres'       => $titles->genresInUse(), // genre => number of titles
            'total'        => $total,
            'titles'       => $titles->cataloguePage($catalogue, $sort === 'new', $perPage, ($page - 1) * $perPage),
            'filterParams' => array_filter(['q' => $q, 'genre' => $genre, 'availability' => $availability, 'sort' => $sort === 'new' ? 'new' : '']),
            'active'       => 'books',
            'pagination'   => service('pager')->makeLinks($page, $perPage, $total, 'librarious'),
        ];

        if (! reader_mode()) {
            return view('pages/books', $data + ['title' => t('Books'), 'admin' => $this->auth->isAdmin()]);
        }

        // Member accounts: search results, or the start page with shelves
        if ($data['filterParams'] || query('page') !== '') {
            // Filter pills change one filter and keep the others; page=1 keeps the results view when no filter is left
            $link = static fn (string $key, string $value) => url('books', array_filter([$key => $value] + $data['filterParams']) + ['page' => '1']);

            return view('reader/results', $data + [
                'pills' => [
                    [t('Availability'), [[t('All books'), $link('availability', ''), ! $availability], [t('Available now'), $link('availability', 'available'), (bool) $availability]]],
                    [t('Sort by'), [[t('A–Z'), $link('sort', ''), $sort !== 'new'], [t('Newest first'), $link('sort', 'new'), $sort === 'new']]],
                ],
                'removeGenre' => $genre !== '' && $q !== '' ? $link('genre', '') : '',
                'title'       => match (true) {
                    $q !== ''            => t('Results for "{q}"', ['q' => $q]),
                    $genre !== ''        => $genre,
                    $availability !== '' => t('Available now'),
                    $sort === 'new'      => t('New in the library'),
                    default              => t('All books'),
                },
            ]);
        }
        $me = $this->auth->member();

        return view('reader/discover', $data + [
            'title'        => t('Discover'),
            'showHeading'  => false,
            'mine'         => $me ? model(LoanModel::class)->memberLoans((int) $me['id'], true) : [],
            'featured'     => model(GenreModel::class)->featuredTiles(), // chosen under Settings → Genres, with icon and colour
            'newest'       => $titles->newest(SHELF_MAX),
            'availableNow' => $titles->availableRandom(SHELF_MAX),
            'firstName'    => trim(explode(' ', (string) ($this->auth->user()['name'] ?? ''))[0]),
        ]);
    }
}
