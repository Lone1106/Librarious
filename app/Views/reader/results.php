<?php
/**
 * Members: search results, a genre or the whole catalogue.
 *
 * @var list<array> $pills       filter groups: [label, list of [label, href, on]]
 * @var string      $removeGenre link that drops the genre filter ('' = no chip)
 * @var string      $genre
 * @var int         $total
 * @var list<array> $titles
 * @var string      $pagination  page links (CodeIgniter Pager)
 */

use App\Cells\ReaderBookCell;

?>
<?= $this->extend('layouts/reader') ?>
<?= $this->section('content') ?>
<div class="reader-filters">
    <?php foreach ($pills as [$groupLabel, $options]): ?>
        <div class="pills" role="group" aria-label="<?= esc($groupLabel) ?>">
            <?php foreach ($options as [$label, $href, $on]): ?><a class="pill" href="<?= esc($href) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= esc($label) ?></a><?php endforeach; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($removeGenre !== ''): ?>
        <a class="chip" href="<?= esc($removeGenre) ?>"><?= esc($genre) ?><?= icon('close') ?><span class="visually-hidden"> – <?= esc(t('Remove filter')) ?></span></a>
    <?php endif; ?>
    <span class="muted small" role="status"><?= esc(t('{count} book(s)', ['count' => $total])) ?></span>
</div>
<?php if ($titles): ?>
    <ul class="reader-grid">
        <?php foreach ($titles as $t): ?>
            <?= view_cell(ReaderBookCell::class, ['book' => $t, 'showAvailability' => true]) ?>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <div class="reader-empty"><p><?= esc(t('No books found.')) ?></p><a class="btn" href="<?= esc(url('books')) ?>"><?= esc(t('Back to the catalogue')) ?></a></div>
<?php endif; ?>
<?= $pagination ?>
<?= $this->endSection() ?>
