<?php
/**
 * @var array  $book
 * @var bool   $showAvailability
 * @var string $status
 * @var string $statusClass
 */
?>
<li class="rbook">
    <a href="<?= esc(title_url((int) ($book['title_id'] ?? $book['id']))) ?>" class="rbook-link">
        <span class="rbook-cover"><?= book_cover($book) ?><?= $showAvailability ? reader_availability($book) : '' ?></span>
        <span class="rbook-title"><?= esc($book['title']) ?></span>
        <?php if ($book['authors']): ?><span class="rbook-authors"><?= esc($book['authors']) ?></span><?php endif; ?>
    </a>
    <?php if ($status !== ''): ?><span class="rbook-extra"><span class="avail <?= esc($statusClass) ?>"><?= esc($status) ?></span></span><?php endif; ?>
</li>
