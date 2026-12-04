<?php
/**
 * The signed-in member's reservations, borrowed books and history.
 *
 * @var list<array> $reserved
 * @var list<array> $lent
 * @var list<array> $history
 */

use App\Cells\LoanItemCell;
use App\Models\LoanModel;

?>
<?= $this->extend(reader_mode() ? 'layouts/reader' : 'layouts/staff') ?>
<?= $this->section('content') ?>
<p class="muted"><?= esc(t('You can have up to {max} books borrowed or reserved at the same time. Loan period: {days} days.', [
    'max' => lending_setting('max_loans'), 'days' => lending_setting('loan_days')])) ?></p>

<section class="card" aria-labelledby="lent-title">
    <h2 id="lent-title"><?= esc(t('Borrowed')) ?> <span class="badge"><?= count($lent) ?></span></h2>
    <?php if (! $lent): ?>
        <p class="muted"><?= esc(t('You have no books at the moment.')) ?></p>
    <?php else: ?>
        <ul class="loan-list">
            <?php foreach ($lent as $l): ?>
                <?= view_cell(LoanItemCell::class, ['loan' => $l, 'kind' => 'lent']) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="card" aria-labelledby="reserved-title">
    <h2 id="reserved-title"><?= esc(t('Reserved')) ?> <span class="badge"><?= count($reserved) ?></span></h2>
    <?php if (! $reserved): ?>
        <p class="muted"><?= esc(t('No reservations. Find a book in the catalogue and reserve it.')) ?></p>
        <a class="btn" href="<?= esc(url('books', ['availability' => 'available'])) ?>"><?= esc(t('Browse available books')) ?></a>
    <?php else: ?>
        <ul class="loan-list">
            <?php foreach ($reserved as $l): ?>
                <?= view_cell(LoanItemCell::class, ['loan' => $l, 'kind' => 'reserved']) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php if ($history): ?>
<section class="card" aria-labelledby="history-title">
    <h2 id="history-title"><?= esc(t('History')) ?></h2>
    <ul class="loan-list loan-list-compact">
        <?php foreach ($history as $l): ?>
            <?= view_cell(LoanItemCell::class, ['loan' => $l, 'kind' => 'history']) ?>
        <?php endforeach; ?>
    </ul>
    <p class="muted small"><?= esc(t('Your lending history is removed after {days} days.', ['days' => LoanModel::HISTORY_DAYS])) ?></p>
</section>
<?php endif; ?>
<?= $this->endSection() ?>
