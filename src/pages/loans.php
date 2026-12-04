<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Loans for staff: reservations waiting for pickup, lent books, overdue books and the history.
// Actions (hand over, return, extend, cancel) are for administrators only (read-only staff can't POST here).

const LOANS_PER_PAGE = 25;
const LOAN_VIEWS = ['reserved' => 'Reservations', 'lent' => 'Lent', 'overdue' => 'Overdue', 'history' => 'History'];

$view = isset(LOAN_VIEWS[query('view')]) ? query('view') : 'lent';
$q = mb_substr(query('q'), 0, 100);
$today = date('Y-m-d');

if (is_post()) {
    $loan = find_loan((int)post('loan_id'));
    $params = array_filter(['view' => $view, 'q' => $q]);
    $done = match ($loan ? post('action') : '') {
        'hand_over' => hand_over($loan) ? t('Handed over. Due back on {date}.', ['date' => format_date(due_date())]) : null,
        'return'    => return_loan($loan) ? t('Returned: no. {no} is available again.', ['no' => $loan['inventory_no']]) : null,
        'extend'    => ($due = extend_loan($loan)) ? t('Extended until {date}.', ['date' => format_date($due)]) : null,
        'cancel'    => cancel_reservation($loan) ? t('The reservation has been cancelled.') : null,
        default     => null,
    };
    $done ? flash('success', $done) : flash('error', t('This loan has already been changed. Please check the list.'));
    redirect('loans', $params);
}

$where = match ($view) {
    'reserved' => ["l.status = 'reserved'"],
    'lent'     => ["l.status = 'lent'"],
    'overdue'  => ["l.status = 'lent'", 'l.due_at < :today'],
    'history'  => ['NOT l.' . OPEN_LOAN_SQL],
};
$args = $view === 'overdue' ? [':today' => $today] : [];
if ($q !== '') {
    $where[] = "(fold(t.title) LIKE :q ESCAPE '\\' OR fold(t.authors) LIKE :q ESCAPE '\\' OR c.inventory_no = :qexact
                 OR fold(m.first_name || ' ' || m.last_name) LIKE :q ESCAPE '\\' OR m.member_no = :qexact)";
    $args[':q'] = like_contains($q);
    $args[':qexact'] = $q;
}
$from = 'FROM loans l JOIN copies c ON c.id = l.copy_id JOIN titles t ON t.id = c.title_id LEFT JOIN members m ON m.id = l.member_id
         WHERE ' . implode(' AND ', $where);
$order = match ($view) {
    'reserved' => 'l.pickup_until, l.id',
    'lent', 'overdue' => 'l.due_at, l.id',
    'history'  => 'l.id DESC',
};

$st = db()->prepare("SELECT COUNT(*) $from");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / LOANS_PER_PAGE));
$page = min($pages, max(1, (int)query('page')));
$st = db()->prepare("SELECT l.*, c.inventory_no, c.title_id, t.title, t.subtitle, t.authors, m.first_name, m.last_name, m.member_no, m.anonymised_at
                     $from ORDER BY $order LIMIT " . LOANS_PER_PAGE . ' OFFSET ' . (($page - 1) * LOANS_PER_PAGE));
$st->execute($args);
$loans = $st->fetchAll();

// Tab counters
$counts = db()->query("SELECT
    SUM(status = 'reserved') AS reserved, SUM(status = 'lent') AS lent,
    SUM(status = 'lent' AND due_at < " . db()->quote($today) . ") AS overdue FROM loans")->fetch();
$admin = is_admin();

layout_header(t('Loans'), 'loans');
?>
<nav class="tabs" aria-label="<?= e(t('Loans')) ?>">
    <?php foreach (LOAN_VIEWS as $key => $label): ?>
        <a href="<?= e(url('loans', array_filter(['view' => $key, 'q' => $q]))) ?>"<?= $view === $key ? ' aria-current="page"' : '' ?>>
            <?= e(t($label)) ?><?php if (isset($counts[$key])): ?> <span class="badge<?= $key === 'overdue' && $counts[$key] ? ' badge-overdue' : '' ?>"><?= (int)$counts[$key] ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

<div class="toolbar">
    <form method="get" action="<?= e(page_url('loans')) ?>" class="filters" role="search" aria-label="<?= e(t('Search loans')) ?>">
        <?= page_field('loans') ?>
        <input type="hidden" name="view" value="<?= e($view) ?>">
        <label for="filter-q" class="visually-hidden"><?= e(t('Search')) ?></label>
        <input type="search" id="filter-q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Title, member, inventory no. …')) ?>">
        <button type="submit" class="btn"><?= e(t('Search')) ?></button>
        <?php if ($q !== ''): ?><a href="<?= e(url('loans', ['view' => $view])) ?>" class="btn btn-ghost"><?= e(t('Reset')) ?></a><?php endif; ?>
    </form>
</div>

<div class="card card-flush">
    <?php if (!$loans): ?>
        <p class="muted pad"><?= e(t('Nothing here.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="loans-caption" tabindex="0">
        <table class="table table-hover">
            <caption id="loans-caption" class="visually-hidden"><?= e(t(LOAN_VIEWS[$view])) ?></caption>
            <thead><tr>
                <th scope="col"><?= e(t('Book')) ?></th>
                <th scope="col"><?= e(t('Inventory no.')) ?></th>
                <th scope="col"><?= e(t('Member')) ?></th>
                <th scope="col"><?= e(match ($view) { 'reserved' => t('Pick up by'), 'history' => t('Status'), default => t('Due') }) ?></th>
                <?php if ($view === 'history'): ?><th scope="col"><?= e(t('Returned')) ?></th><?php endif; ?>
                <?php if ($admin && $view !== 'history'): ?><th scope="col"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($loans as $l): $state = loan_state($l); ?>
                <tr>
                    <td><a href="<?= e(title_url((int)$l['title_id'])) ?>"><?= e(title_label($l)) ?></a>
                        <?php if ($l['authors']): ?><div class="muted small"><?= e($l['authors']) ?></div><?php endif; ?></td>
                    <td><?= e($l['inventory_no']) ?></td>
                    <td><?php if ($l['member_id']): ?>
                            <a href="<?= e(member_url((int)$l['member_id'])) ?>"><?= e($l['anonymised_at'] ? t('Anonymised member') : $l['last_name'] . ', ' . $l['first_name']) ?></a>
                        <?php else: ?><span class="muted"><?= e(t('deleted')) ?></span><?php endif; ?></td>
                    <td>
                        <?php if ($view === 'history'): ?>
                            <?= loan_state_badge($state) ?>
                        <?php elseif ($view === 'reserved'): ?>
                            <?= e(format_date($l['pickup_until'])) ?>
                        <?php else: ?>
                            <?= e(format_date($l['due_at'])) ?> <?= $state === 'overdue' ? loan_state_badge('overdue') : '' ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($view === 'history'): ?><td><?= e(format_date($l['returned_at'])) ?></td><?php endif; ?>
                    <?php if ($admin && $view !== 'history'): ?>
                        <td class="right nowrap">
                            <?php if ($l['status'] === 'reserved'): ?>
                                <?php loan_button('hand_over', (int)$l['id'], t('Hand over'), 'btn-primary'); ?>
                                <?php loan_button('cancel', (int)$l['id'], t('Cancel'), '', t('Cancel this reservation?'), t('Cancel reservation')); ?>
                            <?php else: ?>
                                <?php loan_button('return', (int)$l['id'], t('Return'), 'btn-primary'); ?>
                                <?php loan_button('extend', (int)$l['id'], t('Extend')); ?>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>

<div class="row-between">
    <span class="muted small" role="status"><?= e(t('{count} entries', ['count' => $total])) ?></span>
    <?php render_pagination('loans', $page, $pages, array_filter(['view' => $view, 'q' => $q])); ?>
</div>
<?php layout_footer();
