<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Catalogue: all titles with availability. Visible to staff and members.

const BOOKS_PER_PAGE = 24;

$q = mb_substr(query('q'), 0, 100);
$availability = query('availability') === 'available' ? 'available' : '';
$sort = query('sort') === 'new' ? 'new' : 'title';
$genre = mb_substr(query('genre'), 0, 60);
$genres = title_genres(); // genre => number of titles

// Scanned or typed an ISBN / inventory number → go straight to the book
if ($q !== '') {
    $isbn = normalize_isbn($q);
    $st = db()->prepare('SELECT t.id FROM titles t WHERE t.isbn = ?
                         UNION SELECT c.title_id FROM copies c WHERE c.inventory_no = ? LIMIT 2');
    $st->execute([$isbn ?? '', $q]);
    $hits = $st->fetchAll(PDO::FETCH_COLUMN);
    if (count($hits) === 1) {
        redirect('book', ['id' => $hits[0]]);
    }
}

$where = [];
$args = [];
if ($q !== '') {
    $where[] = '(' . implode(' OR ', array_map(fn($col) => "fold($col) LIKE :q ESCAPE '\\'",
        ['t.title', 't.subtitle', 't.authors', 't.isbn', 't.publisher', 't.genre'])) . ')';
    $args[':q'] = like_contains($q);
}
if ($genre !== '') {
    $where[] = 't.genre = :genre';
    $args[':genre'] = $genre;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$having = $availability === 'available' ? 'WHERE copies_available > 0' : '';

$base = 'SELECT * FROM (SELECT t.*, ' . title_count_columns() . " FROM titles t $whereSql) $having";
$st = db()->prepare("SELECT COUNT(*) FROM ($base)");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / BOOKS_PER_PAGE));
$page = min($pages, max(1, (int)query('page')));

$order = $sort === 'new' ? 'id DESC' : 'title COLLATE ALPHA, subtitle COLLATE ALPHA';
$st = db()->prepare("$base ORDER BY $order LIMIT " . BOOKS_PER_PAGE . ' OFFSET ' . (($page - 1) * BOOKS_PER_PAGE));
$st->execute($args);
$titles = $st->fetchAll();

$filterParams = array_filter(['q' => $q, 'genre' => $genre, 'availability' => $availability, 'sort' => $sort === 'new' ? 'new' : '']);

// Member accounts: the reader front end (start page with shelves, or search results)
if (reader_mode()) {
    $discover = !$filterParams && query('page') === '';
    $grid = function (array $titles): void {
        echo '<ul class="reader-grid">';
        foreach ($titles as $t) {
            reader_book($t, '', reader_availability($t));
        }
        echo '</ul>';
    };
    $pills = function () use ($filterParams, $availability, $sort): void {
        // Changes one filter and keeps the others. page=1 keeps the results view even when no filter is left.
        $link = fn(string $key, string $value) => url('books', array_filter([$key => $value] + $filterParams) + ['page' => '1']);
        $pill = fn(string $label, string $href, bool $on) => '<a class="pill" href="' . e($href) . '"' . ($on ? ' aria-current="true"' : '') . '>' . e($label) . '</a>';
        echo '<div class="pills" role="group" aria-label="' . e(t('Availability')) . '">'
           . $pill(t('All books'), $link('availability', ''), !$availability)
           . $pill(t('Available now'), $link('availability', 'available'), (bool)$availability) . '</div>';
        echo '<div class="pills" role="group" aria-label="' . e(t('Sort by')) . '">'
           . $pill(t('A–Z'), $link('sort', ''), $sort !== 'new')
           . $pill(t('Newest first'), $link('sort', 'new'), $sort === 'new') . '</div>';
        if (($filterParams['genre'] ?? '') !== '' && ($filterParams['q'] ?? '') !== '') {
            echo '<a class="chip" href="' . e($link('genre', '')) . '">' . e($filterParams['genre']) . icon('close')
               . '<span class="visually-hidden"> – ' . e(t('Remove filter')) . '</span></a>';
        }
    };

    if (!$discover) {
        $heading = match (true) {
            $q !== ''             => t('Results for "{q}"', ['q' => $q]),
            $genre !== ''         => $genre,
            $availability !== ''  => t('Available now'),
            $sort === 'new'       => t('New in the library'),
            default               => t('All books'),
        };
        layout_header($heading, 'books');
        echo '<div class="reader-filters">';
        $pills();
        echo '<span class="muted small" role="status">' . e(t('{count} book(s)', ['count' => $total])) . '</span></div>';
        if ($titles) {
            $grid($titles);
        } else {
            echo '<div class="reader-empty"><p>' . e(t('No books found.')) . '</p><a class="btn" href="' . e(url('books')) . '">'
               . e(t('Back to the catalogue')) . '</a></div>';
        }
        render_pagination('books', $page, $pages, $filterParams);
        layout_footer();
        return;
    }

    // Start page
    $me = current_member();
    $mine = $me ? member_loans((int)$me['id'], true) : [];
    $counts = title_count_columns();
    $newest = db()->query("SELECT t.*, $counts FROM titles t ORDER BY t.id DESC LIMIT " . SHELF_MAX)->fetchAll();
    $availableNow = db()->query("SELECT * FROM (SELECT t.*, $counts FROM titles t) WHERE copies_available > 0 ORDER BY RANDOM() LIMIT " . SHELF_MAX)->fetchAll();

    layout_header(t('Discover'), 'books', false);
    $first = trim(explode(' ', (string)(current_user()['name'] ?? ''))[0]);
    ?>
    <section class="hero">
        <div class="hero-glow" aria-hidden="true"></div>
        <?php if ($first !== ''): ?><p class="hero-hello"><?= e(t('Hello, {name}!', ['name' => $first])) ?></p><?php endif; ?>
        <h1 class="hero-title"><?= strtr(e(t('Find your {em}next favourite book{/em}.')), ['{em}' => '<em>', '{/em}' => '</em>']) ?></h1>
        <p class="hero-sub"><?= e(t('Browse the {library} catalogue, see what is on the shelf right now and reserve it online – then just pick it up.', ['library' => club_name()])) ?></p>
        <form method="get" action="<?= e(page_url('books')) ?>" class="hero-search" role="search" aria-label="<?= e(t('Search books')) ?>">
            <?= page_field('books') ?>
            <label for="hero-q" class="visually-hidden"><?= e(t('Search')) ?></label>
            <input type="search" id="hero-q" name="q" placeholder="<?= e(t('Search by title, author, publisher or ISBN …')) ?>">
            <button type="submit" class="hero-search-btn" aria-label="<?= e(t('Search')) ?>" title="<?= e(t('Search')) ?>"><?= icon('search') ?></button>
        </form>
    </section>

    <?php if (!$total): ?>
        <div class="reader-empty"><p><?= e(t('The catalogue is still empty.')) ?></p></div>
    <?php endif; ?>

    <?php if ($newest):
        reader_shelf('shelf-new', t('New in the library'), t('Recently added to the catalogue'), url('books', ['sort' => 'new']), function () use ($newest) {
            foreach ($newest as $t) {
                reader_book($t, '', reader_availability($t));
            }
        });
    endif; ?>

    <?php if ($mine):
        reader_shelf('shelf-mine', t('Your books'), t('Borrowed and reserved'), url('my_loans'), function () use ($mine) {
            foreach ($mine as $l) {
                $state = loan_state($l);
                $line = match ($state) {
                    'reserved' => t('Pick up by {date}', ['date' => format_date($l['pickup_until'])]),
                    'overdue'  => t('Overdue since {date}', ['date' => format_date($l['due_at'])]),
                    default    => t('Due back on {date}', ['date' => format_date($l['due_at'])]),
                };
                reader_book($l, '<span class="avail avail-' . ($state === 'overdue' ? 'late' : ($state === 'reserved' ? 'ready' : 'mine')) . '">' . e($line) . '</span>');
            }
        });
    endif; ?>

    <?php if ($availableNow):
        reader_shelf('shelf-available', t('On the shelf right now'), t('Reserve today, pick up in the next few days'), url('books', ['availability' => 'available']), function () use ($availableNow) {
            // two books per slide
            foreach (array_chunk($availableNow, 2) as $pair) {
                echo '<li class="rrow-pair">';
                array_walk($pair, fn($t) => reader_row($t));
                echo '</li>';
            }
        }, 'list');
    endif; ?>

    <?php if ($genres): ?>
        <section class="shelf" aria-labelledby="genres-title">
            <div class="shelf-head"><div><h2 id="genres-title"><?= e(t('Browse by genre')) ?></h2></div></div>
            <ul class="genre-tiles">
                <?php $i = 0; foreach (array_keys(array_slice($genres, 0, 7, true)) as $g): ?>
                    <li><?php reader_genre_tile((string)$g, url('books', ['genre' => (string)$g]), $i++); ?></li>
                <?php endforeach; ?>
                <li><?php reader_genre_tile(t('All books'), url('books', ['page' => 1]), 7, 'genre-all'); ?></li>
            </ul>
        </section>
    <?php endif; ?>

    <?php
    layout_footer();
    return;
}

layout_header(t('Books'), 'books');
?>
<div class="toolbar">
    <form method="get" action="<?= e(page_url('books')) ?>" class="filters" role="search" aria-label="<?= e(t('Search books')) ?>">
        <?= page_field('books') ?>
        <label for="filter-q" class="visually-hidden"><?= e(t('Search')) ?></label>
        <input type="search" id="filter-q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Title, author, ISBN …')) ?>">
        <?php if ($genres): ?>
            <label for="filter-genre" class="visually-hidden"><?= e(t('Genre')) ?></label>
            <select id="filter-genre" name="genre">
                <option value=""><?= e(t('All genres')) ?></option>
                <?php foreach ($genres as $g => $n): ?>
                    <option value="<?= e((string)$g) ?>"<?= (string)$g === $genre ? ' selected' : '' ?>><?= e((string)$g) ?> (<?= (int)$n ?>)</option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <label for="filter-availability" class="visually-hidden"><?= e(t('Availability')) ?></label>
        <select id="filter-availability" name="availability">
            <option value=""><?= e(t('All books')) ?></option>
            <option value="available"<?= $availability ? ' selected' : '' ?>><?= e(t('Available now')) ?></option>
        </select>
        <label for="filter-sort" class="visually-hidden"><?= e(t('Sort by')) ?></label>
        <select id="filter-sort" name="sort">
            <option value="title"><?= e(t('Sort by title')) ?></option>
            <option value="new"<?= $sort === 'new' ? ' selected' : '' ?>><?= e(t('Newest first')) ?></option>
        </select>
        <button type="submit" class="btn"><?= e(t('Search')) ?></button>
        <?php if ($filterParams): ?><a href="<?= e(url('books')) ?>" class="btn btn-ghost"><?= e(t('Reset')) ?></a><?php endif; ?>
    </form>
    <?php if (is_admin()): ?>
        <div class="actions">
            <a class="btn btn-primary" href="<?= e(url('book_edit')) ?>"><span aria-hidden="true">+</span> <?= e(t('Add book')) ?></a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$titles): ?>
    <div class="card">
        <p class="muted"><?= e($q !== '' || $availability || $genre !== '' ? t('No books found.') : t('The catalogue is still empty.')) ?></p>
        <?php if (is_admin() && $q === '' && !$availability && $genre === ''): ?>
            <a class="btn btn-primary" href="<?= e(url('book_edit')) ?>"><?= e(t('Add the first book')) ?></a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <ul class="book-grid" aria-label="<?= e(t('{count} book(s)', ['count' => $total])) ?>">
        <?php foreach ($titles as $t): $avail = (int)$t['copies_available']; $copies = (int)$t['copies_total']; ?>
            <li class="book-card">
                <a href="<?= e(title_url((int)$t['id'])) ?>" class="book-card-link">
                    <?= book_cover($t) ?>
                    <span class="book-card-body">
                        <strong class="book-card-title"><?= e($t['title']) ?></strong>
                        <?php if ($t['authors']): ?><span class="book-card-authors muted small"><?= e($t['authors']) ?></span><?php endif; ?>
                        <span class="book-card-status">
                            <?php if ($copies === 0): ?>
                                <span class="badge"><?= e(t('No copies')) ?></span>
                            <?php elseif ($avail > 0): ?>
                                <span class="badge badge-available"><?= e($copies > 1 ? t('{n} of {total} available', ['n' => $avail, 'total' => $copies]) : t('Available')) ?></span>
                            <?php else: ?>
                                <span class="badge badge-lent"><?= e(t('Not available')) ?></span>
                            <?php endif; ?>
                        </span>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<div class="row-between">
    <span class="muted small" role="status"><?= e(t('{count} book(s)', ['count' => $total])) ?></span>
    <?php render_pagination('books', $page, $pages, $filterParams); ?>
</div>
<?php layout_footer();
