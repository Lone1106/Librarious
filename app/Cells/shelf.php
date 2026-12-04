<?php
/**
 * @var string      $id
 * @var string      $title
 * @var string      $subtitle
 * @var string|null $moreUrl
 * @var list<array> $books
 * @var string      $kind
 */

use App\Cells\ReaderBookCell;

?>
<section class="shelf<?= $kind === 'list' ? ' shelf-list' : '' ?>" aria-labelledby="<?= esc($id) ?>" data-shelf>
    <div class="shelf-head">
        <div>
            <h2 id="<?= esc($id) ?>"><?= esc($title) ?></h2>
            <?php if ($subtitle !== ''): ?><p><?= esc($subtitle) ?></p><?php endif; ?>
        </div>
        <div class="shelf-arrows" hidden>
            <button type="button" class="shelf-arrow" data-shelf-prev aria-label="<?= esc(t('Scroll back')) ?>"><?= icon('chevron-left') ?></button>
            <button type="button" class="shelf-arrow" data-shelf-next aria-label="<?= esc(t('Scroll on')) ?>"><?= icon('chevron-right') ?></button>
        </div>
    </div>
    <div class="shelf-viewport" data-shelf-viewport>
        <ul class="shelf-track" data-shelf-track>
            <?php if ($kind === 'list'): ?>
                <?php foreach (array_chunk($books, 2) as $pair): // two books per slide ?>
                    <li class="rrow-pair">
                        <?php foreach ($pair as $book): ?>
                            <a class="rrow" href="<?= esc(title_url((int) $book['id'])) ?>">
                                <?= book_cover($book) ?>
                                <span class="rrow-text">
                                    <strong><?= esc($book['title']) ?></strong>
                                    <?php if ($book['authors']): ?><span><?= esc($book['authors']) ?></span><?php endif; ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </li>
                <?php endforeach; ?>
            <?php else: ?>
                <?php foreach ($books as $book): ?>
                    <?= view_cell(ReaderBookCell::class, ['book' => $book, 'showAvailability' => $kind === 'books',
                        'status' => $book['_status'] ?? '', 'statusClass' => $book['_statusClass'] ?? '']) ?>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($moreUrl && $kind === 'list'): ?>
                <li class="shelf-more shelf-more-row">
                    <a class="rrow" href="<?= esc($moreUrl) ?>">
                        <span class="shelf-more-card" aria-hidden="true"><span class="shelf-more-icon"><?= icon('arrow-right') ?></span></span>
                        <span class="rrow-text"><strong><?= esc(t('Show all')) ?><span class="visually-hidden">: <?= esc($title) ?></span></strong></span>
                    </a>
                </li>
            <?php elseif ($moreUrl): ?>
                <li class="shelf-more">
                    <a class="shelf-more-card" href="<?= esc($moreUrl) ?>">
                        <span class="shelf-more-label"><?= esc(t('Show all')) ?><span class="visually-hidden">: <?= esc($title) ?></span></span>
                        <span class="shelf-more-icon" aria-hidden="true"><?= icon('arrow-right') ?></span>
                    </a>
                </li>
            <?php endif; ?>
        </ul>
    </div>
</section>
