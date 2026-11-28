<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// The signed-in member's reservations, borrowed books and history.

$me = current_member();
if (!$me) {
    flash('error', t('Your account is not linked to a member.'));
    redirect(home_page());
}

if (is_post() && post('action') === 'cancel') {
    $loan = find_loan((int)post('loan_id'));
    $ok = $loan && (int)$loan['member_id'] === (int)$me['id'] && cancel_reservation($loan);
    $ok ? flash('success', t('The reservation has been cancelled.')) : flash('error', t('This reservation no longer exists.'));
    redirect('my_loans');
}

$open = member_loans((int)$me['id'], true);
$reserved = array_filter($open, fn($l) => $l['status'] === 'reserved');
$lent = array_filter($open, fn($l) => $l['status'] === 'lent');
$history = member_loans((int)$me['id'], false, 20);

/** One book row with cover. */
$row = function (array $l, string $meta, string $actions = ''): void { ?>
    <li class="loan-item">
        <a href="<?= e(title_url((int)$l['title_id'])) ?>" class="loan-cover" tabindex="-1" aria-hidden="true"><?= book_cover($l) ?></a>
        <div class="loan-body">
            <a href="<?= e(title_url((int)$l['title_id'])) ?>"><strong><?= e(title_label($l)) ?></strong></a>
            <?php if ($l['authors']): ?><div class="muted small"><?= e($l['authors']) ?></div><?php endif; ?>
            <div class="small"><?= $meta ?></div>
        </div>
        <?php if ($actions !== ''): ?><div class="loan-actions"><?= $actions ?></div><?php endif; ?>
    </li>
<?php };

layout_header(t('My loans'), 'my_loans');
?>
<p class="muted"><?= e(t('You can have up to {max} books borrowed or reserved at the same time. Loan period: {days} days.', [
    'max' => lending_setting('max_loans'), 'days' => lending_setting('loan_days')])) ?></p>

<section class="card" aria-labelledby="lent-title">
    <h2 id="lent-title"><?= e(t('Borrowed')) ?> <span class="badge"><?= count($lent) ?></span></h2>
    <?php if (!$lent): ?>
        <p class="muted"><?= e(t('You have no books at the moment.')) ?></p>
    <?php else: ?>
        <ul class="loan-list">
            <?php foreach ($lent as $l): $state = loan_state($l);
                $row($l, ($state === 'overdue' ? loan_state_badge('overdue') . ' ' : '') . e(t('Due back on {date}', ['date' => format_date($l['due_at'])]))); ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="card" aria-labelledby="reserved-title">
    <h2 id="reserved-title"><?= e(t('Reserved')) ?> <span class="badge"><?= count($reserved) ?></span></h2>
    <?php if (!$reserved): ?>
        <p class="muted"><?= e(t('No reservations. Find a book in the catalogue and reserve it.')) ?></p>
        <a class="btn" href="<?= e(url('books', ['availability' => 'available'])) ?>"><?= e(t('Browse available books')) ?></a>
    <?php else: ?>
        <ul class="loan-list">
            <?php foreach ($reserved as $l):
                ob_start();
                loan_button('cancel', (int)$l['id'], t('Cancel reservation'), '', t('Cancel your reservation?'));
                $row($l, e(t('Ready for pickup – please collect it by {date}.', ['date' => format_date($l['pickup_until'])])), (string)ob_get_clean()); ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php if ($history): ?>
<section class="card" aria-labelledby="history-title">
    <h2 id="history-title"><?= e(t('History')) ?></h2>
    <ul class="loan-list loan-list-compact">
        <?php foreach ($history as $l):
            $row($l, loan_state_badge($l['status']) . ' ' . e(format_date($l['returned_at'] ?? $l['lent_at'] ?? $l['reserved_at']))); ?>
        <?php endforeach; ?>
    </ul>
    <p class="muted small"><?= e(t('Your lending history is removed after {days} days.', ['days' => LOAN_HISTORY_DAYS])) ?></p>
</section>
<?php endif; ?>
<?php layout_footer();
