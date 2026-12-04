<?php
/**
 * Members' start page: greeting with search, shelves (new, own books, on the shelf now) and genre tiles.
 *
 * @var int         $total
 * @var list<array>  $featured     genre tiles: name, icon, color (chosen under Settings → Genres)
 * @var list<array> $mine          own open loans
 * @var list<array> $newest
 * @var list<array> $availableNow
 * @var string      $firstName
 */

use App\Cells\ShelfCell;

?>
<?= $this->extend('layouts/reader') ?>
<?= $this->section('content') ?>
<section class="hero">
    <div class="hero-glow" aria-hidden="true"></div>
    <?php if ($firstName !== ''): ?><p class="hero-hello"><?= esc(t('Hello, {name}!', ['name' => $firstName])) ?></p><?php endif; ?>
    <h1 class="hero-title"><?= strtr(esc(t('Find your {em}next favourite book{/em}.')), ['{em}' => '<em>', '{/em}' => '</em>']) ?></h1>
    <p class="hero-sub"><?= esc(t('Browse the {library} catalogue, see what is on the shelf right now and reserve it online – then just pick it up.', ['library' => club_name()])) ?></p>
    <form method="get" action="<?= esc(page_url('books')) ?>" class="hero-search" role="search" aria-label="<?= esc(t('Search books')) ?>">
        <label for="hero-q" class="visually-hidden"><?= esc(t('Search')) ?></label>
        <input type="search" id="hero-q" name="q" placeholder="<?= esc(t('Search by title, author, publisher or ISBN …')) ?>">
        <button type="submit" class="hero-search-btn" aria-label="<?= esc(t('Search')) ?>" title="<?= esc(t('Search')) ?>"><?= icon('search') ?></button>
    </form>
</section>

<?php if (! $total): ?>
    <div class="reader-empty"><p><?= esc(t('The catalogue is still empty.')) ?></p></div>
<?php endif; ?>

<?php if ($newest): ?>
    <?= view_cell(ShelfCell::class, ['id' => 'shelf-new', 'title' => t('New in the library'), 'subtitle' => t('Recently added to the catalogue'),
        'moreUrl' => url('books', ['sort' => 'new']), 'books' => $newest]) ?>
<?php endif; ?>

<?php if ($mine): ?>
    <?= view_cell(ShelfCell::class, ['id' => 'shelf-mine', 'title' => t('Your books'), 'subtitle' => t('Borrowed and reserved'),
        'moreUrl' => url('my_loans'), 'books' => $mine, 'kind' => 'loans']) ?>
<?php endif; ?>

<?php if ($availableNow): ?>
    <?= view_cell(ShelfCell::class, ['id' => 'shelf-available', 'title' => t('On the shelf right now'),
        'subtitle' => t('Reserve today, pick up in the next few days'), 'moreUrl' => url('books', ['availability' => 'available']),
        'books' => $availableNow, 'kind' => 'list']) ?>
<?php endif; ?>

<?php if ($featured): ?>
    <section class="shelf" aria-labelledby="genres-title">
        <div class="shelf-head"><div><h2 id="genres-title"><?= esc(t('Browse by genre')) ?></h2></div></div>
        <ul class="genre-tiles">
            <?php foreach ($featured as $genre): ?>
                <li><?= reader_genre_tile($genre['name'], url('books', ['genre' => $genre['name']]), 'genre-' . $genre['icon'], $genre['color']) ?></li>
            <?php endforeach; ?>
            <li><?= reader_genre_tile(t('All books'), url('books', ['page' => 1]), 'genre-all') ?></li>
        </ul>
    </section>
<?php endif; ?>
<?= $this->endSection() ?>
