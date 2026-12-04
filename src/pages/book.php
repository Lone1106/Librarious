<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Book details with its copies.
//   Members (and staff linked to a member): reserve a copy, cancel their own reservation.
//   Administrators: lend at the counter, hand over reservations, take back, extend, manage copies, delete.
// Anyone linked to a member may POST here (see BORROWER_PAGES), so every action checks its own permission.

$title = requested_title();
if (!$title) {
    flash('error', t('Book not found.'));
    redirect('books');
}
$id = (int)$title['id'];
// Opened by number (older link) while books have readable addresses → show that one
if (!is_post() && query('slug') === '' && pretty_urls() && $title['slug']) {
    redirect('book', ['id' => $id]);
}
$admin = is_admin();
$staff = is_staff();
$me = current_member();

if (is_post()) {
    $action = post('action');
    $back = fn() => redirect('book', ['id' => $id]);

    // Loan actions refer to a loan of this book
    $loan = post('loan_id') !== '' ? find_loan((int)post('loan_id')) : null;
    if ($loan && (int)$loan['title_id'] !== $id) {
        $loan = null;
    }

    if ($action === 'reserve' && $me) {
        $result = reserve_title($me, $title);
        is_int($result)
            ? flash('success', t('Reserved. Please pick up the book by {date}.', ['date' => format_date(find_loan($result)['pickup_until'])]))
            : flash('error', $result);
        $back();
    }

    if ($action === 'cancel' && $loan && ($admin || ($me && (int)$loan['member_id'] === (int)$me['id']))) {
        cancel_reservation($loan)
            ? flash('success', t('The reservation has been cancelled.'))
            : flash('error', t('This reservation no longer exists.'));
        $back();
    }

    if (!$admin) {
        flash('error', t('You do not have permission for this action.'));
        $back();
    }

    switch ($action) {
        case 'lend':
            $copy = find_copy((int)post('copy_id'));
            $member = find_member((int)post('member_id'));
            if (!$copy || (int)$copy['title_id'] !== $id || !$member) {
                flash('error', t('Please choose a copy and a member.'));
                break;
            }
            $result = lend_copy($copy, $member);
            $result === true
                ? flash('success', t('Lent to {name} until {date}.', ['name' => member_name($member), 'date' => format_date(due_date())]))
                : flash('error', $result);
            break;
        case 'hand_over':
            $loan && hand_over($loan)
                ? flash('success', t('Handed over. Due back on {date}.', ['date' => format_date(due_date())]))
                : flash('error', t('This reservation no longer exists.'));
            break;
        case 'return':
            $loan && return_loan($loan)
                ? flash('success', t('Returned: no. {no} is available again.', ['no' => $loan['inventory_no']]))
                : flash('error', t('This loan is already closed.'));
            break;
        case 'extend':
            $due = $loan ? extend_loan($loan) : null;
            $due ? flash('success', t('Extended until {date}.', ['date' => format_date($due)])) : flash('error', t('This loan is already closed.'));
            break;
        case 'add_copies':
            $count = post('count');
            if (!ctype_digit($count) || (int)$count < 1 || (int)$count > 50) {
                flash('error', t('Please enter a number between {min} and {max}.', ['min' => 1, 'max' => 50]));
                break;
            }
            $note = mb_substr(post('note'), 0, 200);
            $numbers = add_copies($id, (int)$count, $note);
            audit('copy.added', 'book', $id, title_label($title), ['copies' => implode(', ', $numbers)]);
            flash('success', t('Copies added. Inventory number(s): {numbers}', ['numbers' => implode(', ', $numbers)]));
            break;
        case 'delete_copy':
            $copy = find_copy((int)post('copy_id'));
            if (!$copy || (int)$copy['title_id'] !== $id || !delete_copy($copy)) {
                flash('error', t('Copies that are reserved or lent cannot be removed.'));
                break;
            }
            audit('copy.deleted', 'book', $id, title_label($title), ['copies' => $copy['inventory_no']]);
            flash('success', t('Copy no. {no} removed.', ['no' => $copy['inventory_no']]));
            break;
        case 'delete_title':
            if (!delete_title($title)) {
                flash('error', t('This book still has reserved or lent copies. Close those loans first.'));
                break;
            }
            flash('success', t('Book "{title}" deleted.', ['title' => title_label($title)]));
            redirect('books');
    }
    $back();
}

$copies = title_copies($id);
$available = array_values(array_filter($copies, fn($c) => !$c['loan_id']));
$nextDue = null;
foreach ($copies as $c) {
    if ($c['loan_status'] === 'lent' && ($nextDue === null || $c['due_at'] < $nextDue)) {
        $nextDue = $c['due_at'];
    }
}

// The signed-in member's own open loan of this book
$myLoan = null;
if ($me) {
    $st = db()->prepare('SELECT l.* FROM loans l JOIN copies c ON c.id = l.copy_id WHERE c.title_id = ? AND l.member_id = ? AND l.' . OPEN_LOAN_SQL);
    $st->execute([$id, $me['id']]);
    $myLoan = $st->fetch() ?: null;
}

// For lending at the counter
$borrowers = $admin && $available ? db()->query("SELECT id, member_no, first_name, last_name FROM members
    WHERE deleted_at IS NULL AND anonymised_at IS NULL AND status != 'former'
    ORDER BY last_name COLLATE ALPHA, first_name COLLATE ALPHA")->fetchAll() : [];

$history = [];
if ($staff) {
    $st = db()->prepare('SELECT l.*, c.inventory_no, m.first_name, m.last_name, m.anonymised_at FROM loans l
        JOIN copies c ON c.id = l.copy_id LEFT JOIN members m ON m.id = l.member_id
        WHERE c.title_id = ? AND NOT l.' . OPEN_LOAN_SQL . ' ORDER BY l.id DESC LIMIT 20');
    $st->execute([$id]);
    $history = $st->fetchAll();
}

$memberLink = function (array $row): string {
    if (!$row['member_id']) {
        return '<span class="muted">' . e(t('deleted')) . '</span>';
    }
    return '<a href="' . e(member_url((int)$row['member_id'])) . '">' . e($row['anonymised_at'] ? t('Anonymised member') : $row['first_name'] . ' ' . $row['last_name']) . '</a>';
};

// Reader layout (member accounts): more books by the same author below the details
$reader = reader_mode();
$sameAuthor = [];
if ($reader && trim((string)$title['authors']) !== '') {
    $st = db()->prepare('SELECT t.*, ' . title_count_columns() . ' FROM titles t WHERE t.authors = ? AND t.id != ? ORDER BY t.title COLLATE ALPHA LIMIT ' . SHELF_MAX);
    $st->execute([$title['authors'], $id]);
    $sameAuthor = $st->fetchAll();
}
$sameGenre = [];
if ($reader && (string)$title['genre'] !== '') {
    $st = db()->prepare('SELECT t.*, ' . title_count_columns() . ' FROM titles t WHERE t.genre = ? AND t.id != ? AND COALESCE(t.authors, \'\') != ?
        ORDER BY RANDOM() LIMIT ' . SHELF_MAX);
    $st->execute([$title['genre'], $id, (string)$title['authors']]);
    $sameGenre = $st->fetchAll();
}

layout_header($title['title'], 'books', !$reader);
?>
<?php if ($reader): ?>
<a href="<?= e(url('books')) ?>" class="reader-back"><?= icon('chevron-left') ?><?= e(t('Back to the catalogue')) ?></a>
<?php else: ?>
<div class="toolbar">
    <a href="<?= e(url('books')) ?>" class="btn btn-ghost"><?= e(t('Back to the catalogue')) ?></a>
    <?php if ($admin): ?>
        <div class="actions"><a href="<?= e(url('book_edit', ['id' => $id])) ?>" class="btn"><?= e(t('Edit')) ?></a></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<section class="<?= $reader ? 'book-detail book-detail-reader' : 'card book-detail' ?>" aria-label="<?= e(t('Book details')) ?>">
    <?= book_cover($title, 'lg') ?>
    <div class="book-info">
        <?php if ($reader): ?>
            <?php if ($title['genre']): ?><a class="book-genre" href="<?= e(url('books', ['genre' => $title['genre']])) ?>"><?= e($title['genre']) ?></a><?php endif; ?>
            <h1 class="reader-book-title"><?= e($title['title']) ?></h1>
        <?php endif; ?>
        <?php if ($title['subtitle']): ?><p class="book-subtitle"><?= e($title['subtitle']) ?></p><?php endif; ?>
        <?php if ($title['authors']): ?><p class="book-authors"><?= e($title['authors']) ?></p><?php endif; ?>

        <div class="borrow-box">
            <?php if ($myLoan && $myLoan['status'] === 'reserved'): ?>
                <p><span class="badge badge-reserved"><?= e(t('Reserved for you')) ?></span>
                    <?= e(t('Please pick it up by {date}.', ['date' => format_date($myLoan['pickup_until'])])) ?></p>
                <form method="post" data-confirm="<?= e(t('Cancel your reservation?')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="loan_id" value="<?= (int)$myLoan['id'] ?>">
                    <button type="submit" class="btn btn-sm"><?= e(t('Cancel reservation')) ?></button>
                </form>
            <?php elseif ($myLoan): ?>
                <p><?= loan_state_badge(loan_state($myLoan)) ?>
                    <?= e(t('You have borrowed this book. Due back on {date}.', ['date' => format_date($myLoan['due_at'])])) ?></p>
            <?php else: ?>
                <p>
                    <?php if (!$copies): ?>
                        <span class="badge"><?= e(t('No copies')) ?></span>
                    <?php elseif ($available): ?>
                        <span class="badge badge-available"><?= e(t('{n} of {total} available', ['n' => count($available), 'total' => count($copies)])) ?></span>
                    <?php else: ?>
                        <span class="badge badge-lent"><?= e(t('Not available')) ?></span>
                        <?php if ($nextDue): ?><span class="muted small"><?= e(t('Expected back on {date}', ['date' => format_date($nextDue)])) ?></span><?php endif; ?>
                    <?php endif; ?>
                </p>
                <?php if ($me && $available): $problem = borrow_problem($me, $id); ?>
                    <?php if ($problem): ?>
                        <p class="muted small"><?= e($problem) ?></p>
                    <?php else: ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reserve">
                            <button type="submit" class="btn btn-primary"><?= e(t('Reserve')) ?></button>
                            <span class="muted small"><?= e(t('Then pick it up within {days} days.', ['days' => lending_setting('pickup_days')])) ?></span>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <dl class="info-list">
            <?php foreach (['genre' => t('Genre'), 'isbn' => t('ISBN'), 'publisher' => t('Publisher'), 'published' => t('Published'), 'pages' => t('Pages'), 'language' => t('Language')] as $key => $label): ?>
                <?php if ((string)$title[$key] !== ''): ?>
                    <dt><?= e($label) ?></dt><dd><?= e($title[$key]) ?></dd>
                <?php endif; ?>
            <?php endforeach; ?>
        </dl>
        <?php if ($title['description']): ?>
            <div class="book-description"><?= nl2br(e($title['description'])) ?></div>
        <?php endif; ?>
    </div>
</section>

<?php if ($sameAuthor):
    reader_shelf('shelf-author', t('More by {author}', ['author' => $title['authors']]), '', null, function () use ($sameAuthor) {
        foreach ($sameAuthor as $t) {
            reader_book($t, '', reader_availability($t));
        }
    });
endif; ?>

<?php if ($sameGenre):
    reader_shelf('shelf-genre', t('More from {genre}', ['genre' => $title['genre']]), '', url('books', ['genre' => $title['genre']]), function () use ($sameGenre) {
        foreach ($sameGenre as $t) {
            reader_book($t, '', reader_availability($t));
        }
    });
endif; ?>

<?php if ($staff): ?>
<section class="card card-form" aria-labelledby="copies-title">
    <div class="row-between card-head">
        <h2 id="copies-title"><?= e(t('Copies')) ?></h2>
    </div>

    <?php if ($admin && $available && $borrowers): ?>
        <form method="post" class="lend-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="lend">
            <div class="field">
                <label for="lend-member"><?= e(t('Lend to')) ?></label>
                <select id="lend-member" name="member_id" required>
                    <option value=""><?= e(t('Choose member …')) ?></option>
                    <?php foreach ($borrowers as $b): ?>
                        <option value="<?= (int)$b['id'] ?>"><?= e($b['last_name'] . ', ' . $b['first_name']) ?><?= $b['member_no'] ? ' (' . e($b['member_no']) . ')' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="lend-copy"><?= e(t('Copy')) ?></label>
                <select id="lend-copy" name="copy_id" required>
                    <?php foreach ($available as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e(t('no. {no}', ['no' => $c['inventory_no']])) ?><?= $c['note'] ? ' – ' . e($c['note']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?= e(t('Lend')) ?></button>
            <span class="help"><?= e(t('Due back in {days} days.', ['days' => lending_setting('loan_days')])) ?></span>
        </form>
    <?php endif; ?>

    <?php if (!$copies): ?>
        <p class="muted"><?= e(t('No copies yet.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="copies-title" tabindex="0">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('Inventory no.')) ?></th>
                <th scope="col"><?= e(t('Status')) ?></th>
                <th scope="col"><?= e(t('Member')) ?></th>
                <th scope="col"><?= e(t('Until')) ?></th>
                <th scope="col"><?= e(t('Note')) ?></th>
                <?php if ($admin): ?><th scope="col"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($copies as $c): $state = loan_state($c); ?>
                <tr>
                    <td><strong><?= e($c['inventory_no']) ?></strong></td>
                    <td><?= loan_state_badge($state) ?></td>
                    <td><?= $c['loan_id'] ? $memberLink($c) : '' ?></td>
                    <td><?= e(format_date($c['loan_status'] === 'reserved' ? $c['pickup_until'] : $c['due_at'])) ?></td>
                    <td class="muted small"><?= e($c['note']) ?></td>
                    <?php if ($admin): ?>
                        <td class="right nowrap">
                            <?php if ($c['loan_status'] === 'reserved'): ?>
                                <?php loan_button('hand_over', (int)$c['loan_id'], t('Hand over'), 'btn-primary'); ?>
                                <?php loan_button('cancel', (int)$c['loan_id'], t('Cancel'), '', t('Cancel this reservation?'), t('Cancel reservation')); ?>
                            <?php elseif ($c['loan_status'] === 'lent'): ?>
                                <?php loan_button('return', (int)$c['loan_id'], t('Return'), 'btn-primary'); ?>
                                <?php loan_button('extend', (int)$c['loan_id'], t('Extend')); ?>
                            <?php else: ?>
                                <form method="post" data-confirm="<?= e(t('Remove copy no. {no}? Its lending history is deleted too.', ['no' => $c['inventory_no']])) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_copy">
                                    <input type="hidden" name="copy_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger"><?= e(t('Remove')) ?><span class="visually-hidden">: <?= e(t('no. {no}', ['no' => $c['inventory_no']])) ?></span></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <?php if ($admin): ?>
        <form method="post" class="add-copies">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_copies">
            <div class="field">
                <label for="add-count"><?= e(t('Add copies')) ?></label>
                <input id="add-count" type="number" name="count" value="1" min="1" max="50" required>
            </div>
            <div class="field">
                <label for="add-note"><?= e(t('Note (optional)')) ?></label>
                <input id="add-note" type="text" name="note" maxlength="200" placeholder="<?= e(t('e.g. shelf, condition, donated by …')) ?>">
            </div>
            <button type="submit" class="btn"><?= e(t('Add')) ?></button>
        </form>
    <?php endif; ?>
</section>

<?php if ($history): ?>
<section class="card card-form" aria-labelledby="history-title">
    <h2 id="history-title"><?= e(t('Lending history')) ?></h2>
    <div class="table-scroll" role="region" aria-labelledby="history-title" tabindex="0">
    <table class="table">
        <thead><tr>
            <th scope="col"><?= e(t('Inventory no.')) ?></th>
            <th scope="col"><?= e(t('Member')) ?></th>
            <th scope="col"><?= e(t('Status')) ?></th>
            <th scope="col"><?= e(t('Lent')) ?></th>
            <th scope="col"><?= e(t('Returned')) ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <tr>
                <td><?= e($h['inventory_no']) ?></td>
                <td><?= $memberLink($h) ?></td>
                <td><?= loan_state_badge($h['status']) ?></td>
                <td><?= e(format_date($h['lent_at'] ?? $h['reserved_at'])) ?></td>
                <td><?= e(format_date($h['returned_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>
<?php endif; ?>

<?php if ($admin): ?>
    <form method="post" class="danger-zone" data-confirm="<?= e(t('Delete "{title}" with all copies and their lending history?', ['title' => title_label($title)])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_title">
        <button type="submit" class="btn btn-danger"<?= title_open_loans($id) ? ' disabled' : '' ?>><?= e(t('Delete book')) ?></button>
        <?php if (title_open_loans($id)): ?><span class="muted small"><?= e(t('Possible once no copy is reserved or lent.')) ?></span><?php endif; ?>
    </form>
<?php endif; ?>
<?php endif; ?>
<?php layout_footer();
