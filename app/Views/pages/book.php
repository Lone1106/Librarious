<?php
/**
 * Book details. Members: reserve / cancel. Staff: copies and lending history. Administrators: lend, hand over,
 * return, extend, manage copies, delete.
 *
 * @var array       $book           the title record
 * @var bool        $reader         reader layout (member accounts)
 * @var bool        $admin
 * @var bool        $staff
 * @var array|null  $me             the signed-in user's member record
 * @var list<array> $copies         with their open loan
 * @var list<array> $available      copies without open loan
 * @var string|null $nextDue
 * @var array|null  $myLoan         the member's own open loan of this book
 * @var string|null $borrowProblem  why the member can't reserve it
 * @var list<array> $borrowers      members for lending at the counter
 * @var list<array> $history        closed loans
 * @var int         $openLoans
 * @var list<array> $sameAuthor
 * @var list<array> $sameGenre
 */

use App\Cells\LoanButtonCell;
use App\Cells\ShelfCell;

$id = (int) $book['id'];
?>
<?= $this->extend($reader ? 'layouts/reader' : 'layouts/staff') ?>
<?= $this->section('content') ?>
<?php if ($reader): ?>
<a href="<?= esc(url('books')) ?>" class="reader-back"><?= icon('chevron-left') ?><?= esc(t('Back to the catalogue')) ?></a>
<?php else: ?>
<div class="toolbar">
    <a href="<?= esc(url('books')) ?>" class="btn btn-ghost"><?= esc(t('Back to the catalogue')) ?></a>
    <?php if ($admin): ?>
        <div class="actions"><a href="<?= esc(url('book_edit', ['id' => $id])) ?>" class="btn"><?= esc(t('Edit')) ?></a></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<section class="<?= $reader ? 'book-detail book-detail-reader' : 'card book-detail' ?>" aria-label="<?= esc(t('Book details')) ?>">
    <?= book_cover($book, 'lg') ?>
    <div class="book-info">
        <?php if ($reader): ?>
            <?php if ($book['genre']): ?><a class="book-genre" href="<?= esc(url('books', ['genre' => $book['genre']])) ?>"><?= esc($book['genre']) ?></a><?php endif; ?>
            <h1 class="reader-book-title"><?= esc($book['title']) ?></h1>
        <?php endif; ?>
        <?php if ($book['subtitle']): ?><p class="book-subtitle"><?= esc($book['subtitle']) ?></p><?php endif; ?>
        <?php if ($reader && $book['authors']): ?><p class="book-authors"><?= esc($book['authors']) ?></p><?php endif; ?>

        <div class="borrow-box">
            <?php if ($myLoan && $myLoan['status'] === 'reserved'): ?>
                <p><span class="badge badge-reserved"><?= esc(t('Reserved for you')) ?></span>
                    <?= esc(t('Please pick it up by {date}.', ['date' => format_date($myLoan['pickup_until'])])) ?></p>
                <form method="post" data-confirm="<?= esc(t('Cancel your reservation?')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="loan_id" value="<?= (int) $myLoan['id'] ?>">
                    <button type="submit" class="btn btn-sm"><?= esc(t('Cancel reservation')) ?></button>
                </form>
            <?php elseif ($myLoan): ?>
                <p><?= loan_state_badge(loan_state($myLoan)) ?>
                    <?= esc(t('You have borrowed this book. Due back on {date}.', ['date' => format_date($myLoan['due_at'])])) ?></p>
            <?php else: ?>
                <p>
                    <?php if (! $copies): ?>
                        <span class="badge"><?= esc(t('No copies')) ?></span>
                    <?php elseif ($available): ?>
                        <span class="badge badge-available"><?= esc(t('{n} of {total} available', ['n' => count($available), 'total' => count($copies)])) ?></span>
                    <?php else: ?>
                        <span class="badge badge-lent"><?= esc(t('Not available')) ?></span>
                        <?php if ($nextDue): ?><span class="muted small"><?= esc(t('Expected back on {date}', ['date' => format_date($nextDue)])) ?></span><?php endif; ?>
                    <?php endif; ?>
                </p>
                <?php if ($me && $available): $problem = $borrowProblem; ?>
                    <?php if ($problem): ?>
                        <p class="muted small"><?= esc($problem) ?></p>
                    <?php else: ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reserve">
                            <button type="submit" class="btn btn-primary"><?= esc(t('Reserve')) ?></button>
                            <span class="muted small"><?= esc(t('Then pick it up within {days} days.', ['days' => lending_setting('pickup_days')])) ?></span>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <dl class="info-list">
            <?php // Staff view: the author is one of the details (members see it under the title) ?>
            <?php if (! $reader && $book['authors']): ?><dt><?= esc(t('Author')) ?></dt><dd><?= esc($book['authors']) ?></dd><?php endif; ?>
            <?php foreach (['genre' => t('Genre'), 'isbn' => t('ISBN'), 'publisher' => t('Publisher'), 'published' => t('Published'), 'pages' => t('Pages'), 'language' => t('Language')] as $key => $label): ?>
                <?php if ((string) $book[$key] !== ''): ?>
                    <dt><?= esc($label) ?></dt><dd><?= esc($book[$key]) ?></dd>
                <?php endif; ?>
            <?php endforeach; ?>
        </dl>
        <?php if ($book['description']): ?>
            <div class="book-description"><?= nl2br(esc($book['description'])) ?></div>
        <?php endif; ?>
    </div>
</section>

<?php if ($sameAuthor): ?>
    <?= view_cell(ShelfCell::class, ['id' => 'shelf-author', 'title' => t('More by {author}', ['author' => $book['authors']]), 'books' => $sameAuthor]) ?>
<?php endif; ?>

<?php if ($sameGenre): ?>
    <?= view_cell(ShelfCell::class, ['id' => 'shelf-genre', 'title' => t('More from {genre}', ['genre' => $book['genre']]),
        'moreUrl' => url('books', ['genre' => $book['genre']]), 'books' => $sameGenre]) ?>
<?php endif; ?>

<?php if ($staff): ?>
<section class="card card-form" aria-labelledby="copies-title">
    <div class="row-between card-head">
        <h2 id="copies-title"><?= esc(t('Copies')) ?></h2>
    </div>

    <?php if ($admin && $available && $borrowers): ?>
        <form method="post" class="lend-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="lend">
            <div class="field">
                <label for="lend-member"><?= esc(t('Lend to')) ?></label>
                <select id="lend-member" name="member_id" required>
                    <option value=""><?= esc(t('Choose member …')) ?></option>
                    <?php foreach ($borrowers as $b): ?>
                        <option value="<?= (int) $b['id'] ?>"><?= esc($b['last_name'] . ', ' . $b['first_name']) ?><?= $b['member_no'] ? ' (' . esc($b['member_no']) . ')' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="lend-copy"><?= esc(t('Copy')) ?></label>
                <select id="lend-copy" name="copy_id" required>
                    <?php foreach ($available as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"><?= esc(t('no. {no}', ['no' => $c['inventory_no']])) ?><?= $c['note'] ? ' – ' . esc($c['note']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?= esc(t('Lend')) ?></button>
            <span class="help"><?= esc(t('Due back in {days} days.', ['days' => lending_setting('loan_days')])) ?></span>
        </form>
    <?php endif; ?>

    <?php if (! $copies): ?>
        <p class="muted"><?= esc(t('No copies yet.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="copies-title" tabindex="0">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= esc(t('Inventory no.')) ?></th>
                <th scope="col"><?= esc(t('Status')) ?></th>
                <th scope="col"><?= esc(t('Member')) ?></th>
                <th scope="col"><?= esc(t('Until')) ?></th>
                <th scope="col"><?= esc(t('Note')) ?></th>
                <?php if ($admin): ?><th scope="col"><span class="visually-hidden"><?= esc(t('Actions')) ?></span></th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($copies as $c): $state = loan_state($c); ?>
                <tr>
                    <td><strong><?= esc($c['inventory_no']) ?></strong></td>
                    <td><?= loan_state_badge($state) ?></td>
                    <td><?= $c['loan_id'] ? member_link($c) : '' ?></td>
                    <td><?= esc(format_date($c['loan_status'] === 'reserved' ? $c['pickup_until'] : $c['due_at'])) ?></td>
                    <td class="muted small"><?= esc($c['note']) ?></td>
                    <?php if ($admin): ?>
                        <td class="right nowrap">
                            <?php if ($c['loan_status'] === 'reserved'): ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'hand_over', 'loanId' => (int) $c['loan_id'], 'label' => t('Hand over'), 'class' => 'btn-primary']) ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'cancel', 'loanId' => (int) $c['loan_id'], 'label' => t('Cancel'),
                                    'confirm' => t('Cancel this reservation?'), 'confirmButton' => t('Cancel reservation')]) ?>
                            <?php elseif ($c['loan_status'] === 'lent'): ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'return', 'loanId' => (int) $c['loan_id'], 'label' => t('Return'), 'class' => 'btn-primary']) ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'extend', 'loanId' => (int) $c['loan_id'], 'label' => t('Extend')]) ?>
                            <?php else: ?>
                                <form method="post" data-confirm="<?= esc(t('Remove copy no. {no}? Its lending history is deleted too.', ['no' => $c['inventory_no']])) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_copy">
                                    <input type="hidden" name="copy_id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger"><?= esc(t('Remove')) ?><span class="visually-hidden">: <?= esc(t('no. {no}', ['no' => $c['inventory_no']])) ?></span></button>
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
                <label for="add-count"><?= esc(t('Add copies')) ?></label>
                <input id="add-count" type="number" name="count" value="1" min="1" max="50" required>
            </div>
            <div class="field">
                <label for="add-note"><?= esc(t('Note (optional)')) ?></label>
                <input id="add-note" type="text" name="note" maxlength="200" placeholder="<?= esc(t('e.g. shelf, condition, donated by …')) ?>">
            </div>
            <button type="submit" class="btn"><?= esc(t('Add')) ?></button>
        </form>
    <?php endif; ?>
</section>

<?php if ($history): ?>
<section class="card card-form" aria-labelledby="history-title">
    <h2 id="history-title"><?= esc(t('Lending history')) ?></h2>
    <div class="table-scroll" role="region" aria-labelledby="history-title" tabindex="0">
    <table class="table">
        <thead><tr>
            <th scope="col"><?= esc(t('Inventory no.')) ?></th>
            <th scope="col"><?= esc(t('Member')) ?></th>
            <th scope="col"><?= esc(t('Status')) ?></th>
            <th scope="col"><?= esc(t('Lent')) ?></th>
            <th scope="col"><?= esc(t('Returned')) ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <tr>
                <td><?= esc($h['inventory_no']) ?></td>
                <td><?= member_link($h) ?></td>
                <td><?= loan_state_badge($h['status']) ?></td>
                <td><?= esc(format_date($h['lent_at'] ?? $h['reserved_at'])) ?></td>
                <td><?= esc(format_date($h['returned_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>
<?php endif; ?>

<?php if ($admin): ?>
    <form method="post" class="danger-zone" data-confirm="<?= esc(t('Delete "{title}" with all copies and their lending history?', ['title' => title_label($book)])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_title">
        <button type="submit" class="btn btn-danger"<?= $openLoans ? ' disabled' : '' ?>><?= esc(t('Delete book')) ?></button>
        <?php if ($openLoans): ?><span class="muted small"><?= esc(t('Possible once no copy is reserved or lent.')) ?></span><?php endif; ?>
    </form>
<?php endif; ?>
<?php endif; ?>
<?= $this->endSection() ?>
