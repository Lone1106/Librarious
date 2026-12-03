<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Catalogue: all titles with availability. Visible to staff and members.

const BOOKS_PER_PAGE = 24;

$q = mb_substr(query('q'), 0, 100);
$availability = query('availability') === 'available' ? 'available' : '';
$sort = query('sort') === 'new' ? 'new' : 'title';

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
        ['t.title', 't.subtitle', 't.authors', 't.isbn', 't.publisher'])) . ')';
    $args[':q'] = like_contains($q);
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

$filterParams = array_filter(['q' => $q, 'availability' => $availability, 'sort' => $sort === 'new' ? 'new' : '']);

layout_header(t('Books'), 'books');
?>
<div class="toolbar">
    <form method="get" class="filters" role="search" aria-label="<?= e(t('Search books')) ?>">
        <input type="hidden" name="p" value="books">
        <label for="filter-q" class="visually-hidden"><?= e(t('Search')) ?></label>
        <input type="search" id="filter-q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Title, author, ISBN …')) ?>">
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
        <p class="muted"><?= e($q !== '' || $availability ? t('No books found.') : t('The catalogue is still empty.')) ?></p>
        <?php if (is_admin() && $q === '' && !$availability): ?>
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
