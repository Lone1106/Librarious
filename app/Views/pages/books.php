<?php
/**
 * Catalogue for staff.
 *
 * @var string      $q
 * @var string      $availability
 * @var string      $sort
 * @var string      $genre
 * @var array       $genres        genre => number of titles
 * @var int         $total
 * @var list<array> $titles
 * @var array       $filterParams
 * @var bool        $admin
 * @var string      $pagination    page links (CodeIgniter Pager)
 */
?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<div class="toolbar">
    <form method="get" action="<?= esc(page_url('books')) ?>" class="filters" role="search" aria-label="<?= esc(t('Search books')) ?>">
        <label for="filter-q" class="visually-hidden"><?= esc(t('Search')) ?></label>
        <input type="search" id="filter-q" name="q" value="<?= esc($q) ?>" placeholder="<?= esc(t('Title, author, ISBN …')) ?>">
        <?php if ($genres): ?>
            <label for="filter-genre" class="visually-hidden"><?= esc(t('Genre')) ?></label>
            <select id="filter-genre" name="genre">
                <option value=""><?= esc(t('All genres')) ?></option>
                <?php foreach ($genres as $g => $n): ?>
                    <option value="<?= esc((string) $g) ?>"<?= (string) $g === $genre ? ' selected' : '' ?>><?= esc((string) $g) ?> (<?= (int) $n ?>)</option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <label for="filter-availability" class="visually-hidden"><?= esc(t('Availability')) ?></label>
        <select id="filter-availability" name="availability">
            <option value=""><?= esc(t('All books')) ?></option>
            <option value="available"<?= $availability ? ' selected' : '' ?>><?= esc(t('Available now')) ?></option>
        </select>
        <label for="filter-sort" class="visually-hidden"><?= esc(t('Sort by')) ?></label>
        <select id="filter-sort" name="sort">
            <option value="title"><?= esc(t('Sort by title')) ?></option>
            <option value="new"<?= $sort === 'new' ? ' selected' : '' ?>><?= esc(t('Newest first')) ?></option>
        </select>
        <button type="submit" class="btn btn-icon" title="<?= esc(t('Search')) ?>"><?= icon('search') ?><span class="visually-hidden"><?= esc(t('Search')) ?></span></button>
        <?php if ($filterParams): ?><a href="<?= esc(url('books')) ?>" class="btn btn-ghost"><?= esc(t('Reset')) ?></a><?php endif; ?>
    </form>
    <?php if ($admin): ?>
        <div class="actions">
            <a class="btn btn-primary" href="<?= esc(url('book_edit')) ?>"><span aria-hidden="true">+</span> <?= esc(t('Add book')) ?></a>
        </div>
    <?php endif; ?>
</div>

<?php if (! $titles): ?>
    <div class="card">
        <p class="muted"><?= esc($q !== '' || $availability || $genre !== '' ? t('No books found.') : t('The catalogue is still empty.')) ?></p>
        <?php if ($admin && $q === '' && ! $availability && $genre === ''): ?>
            <a class="btn btn-primary" href="<?= esc(url('book_edit')) ?>"><?= esc(t('Add the first book')) ?></a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <ul class="book-grid" aria-label="<?= esc(t('{count} book(s)', ['count' => $total])) ?>">
        <?php foreach ($titles as $t): $avail = (int) $t['copies_available']; $copies = (int) $t['copies_total']; ?>
            <li class="book-card">
                <a href="<?= esc(title_url((int) $t['id'])) ?>" class="book-card-link">
                    <?= book_cover($t) ?>
                    <span class="book-card-body">
                        <strong class="book-card-title"><?= esc($t['title']) ?></strong>
                        <?php if ($t['authors']): ?><span class="book-card-authors muted small"><?= esc($t['authors']) ?></span><?php endif; ?>
                        <span class="book-card-status">
                            <?php if ($copies === 0): ?>
                                <span class="badge"><?= esc(t('No copies')) ?></span>
                            <?php elseif ($avail > 0): ?>
                                <span class="badge badge-available"><?= esc($copies > 1 ? t('{n} of {total} available', ['n' => $avail, 'total' => $copies]) : t('Available')) ?></span>
                            <?php else: ?>
                                <span class="badge badge-lent"><?= esc(t('Not available')) ?></span>
                            <?php endif; ?>
                        </span>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<div class="row-between">
    <span class="muted small" role="status"><?= esc(t('{count} book(s)', ['count' => $total])) ?></span>
    <?= $pagination ?>
</div>
<?= $this->endSection() ?>
