<?php
/**
 * @var array  $loan
 * @var string $kind
 * @var string $badge
 * @var string $text
 */

use App\Cells\LoanButtonCell;

?>
<li class="loan-item">
    <a href="<?= esc(title_url((int) $loan['title_id'])) ?>" class="loan-cover" tabindex="-1" aria-hidden="true"><?= book_cover($loan) ?></a>
    <div class="loan-body">
        <a href="<?= esc(title_url((int) $loan['title_id'])) ?>"><strong><?= esc(title_label($loan)) ?></strong></a>
        <?php if ($loan['authors']): ?><div class="muted small"><?= esc($loan['authors']) ?></div><?php endif; ?>
        <div class="small"><?= $badge !== '' ? loan_state_badge($badge) . ' ' : '' ?><?= esc($text) ?></div>
    </div>
    <?php if ($kind === 'reserved'): ?>
        <div class="loan-actions">
            <?= view_cell(LoanButtonCell::class, ['action' => 'cancel', 'loanId' => (int) $loan['id'], 'label' => t('Cancel reservation'),
                'confirm' => t('Cancel your reservation?')]) ?>
        </div>
    <?php endif; ?>
</li>
