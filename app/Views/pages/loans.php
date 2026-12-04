<?php
/**
 * Loans for staff.
 *
 * @var string      $view    reserved, lent, overdue or history
 * @var string      $q
 * @var int         $total
 * @var string      $pagination  page links (CodeIgniter Pager)
 * @var list<array> $loans
 * @var array       $counts  numbers per tab
 * @var bool        $admin
 */

use App\Cells\LoanButtonCell;
use App\Controllers\Loans;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<nav class="tabs" aria-label="<?= esc(t('Loans')) ?>">
    <?php foreach (Loans::VIEWS as $key => $label): ?>
        <a href="<?= esc(url('loans', array_filter(['view' => $key, 'q' => $q]))) ?>"<?= $view === $key ? ' aria-current="page"' : '' ?>>
            <?= esc(t($label)) ?><?php if (isset($counts[$key])): ?> <span class="badge<?= $key === 'overdue' && $counts[$key] ? ' badge-overdue' : '' ?>"><?= (int) $counts[$key] ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

<div class="toolbar">
    <form method="get" action="<?= esc(page_url('loans')) ?>" class="filters" role="search" aria-label="<?= esc(t('Search loans')) ?>">
        <input type="hidden" name="view" value="<?= esc($view) ?>">
        <label for="filter-q" class="visually-hidden"><?= esc(t('Search')) ?></label>
        <input type="search" id="filter-q" name="q" value="<?= esc($q) ?>" placeholder="<?= esc(t('Title, member, inventory no. …')) ?>">
        <button type="submit" class="btn"><?= esc(t('Search')) ?></button>
        <?php if ($q !== ''): ?><a href="<?= esc(url('loans', ['view' => $view])) ?>" class="btn btn-ghost"><?= esc(t('Reset')) ?></a><?php endif; ?>
    </form>
</div>

<div class="card card-flush">
    <?php if (!$loans): ?>
        <p class="muted pad"><?= esc(t('Nothing here.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="loans-caption" tabindex="0">
        <table class="table table-hover">
            <caption id="loans-caption" class="visually-hidden"><?= esc(t(Loans::VIEWS[$view])) ?></caption>
            <thead><tr>
                <th scope="col"><?= esc(t('Book')) ?></th>
                <th scope="col"><?= esc(t('Inventory no.')) ?></th>
                <th scope="col"><?= esc(t('Member')) ?></th>
                <th scope="col"><?= esc(match ($view) { 'reserved' => t('Pick up by'), 'history' => t('Status'), default => t('Due') }) ?></th>
                <?php if ($view === 'history'): ?><th scope="col"><?= esc(t('Returned')) ?></th><?php endif; ?>
                <?php if ($admin && $view !== 'history'): ?><th scope="col"><span class="visually-hidden"><?= esc(t('Actions')) ?></span></th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($loans as $l): $state = loan_state($l); ?>
                <tr>
                    <td><a href="<?= esc(title_url((int) $l['title_id'])) ?>"><?= esc(title_label($l)) ?></a>
                        <?php if ($l['authors']): ?><div class="muted small"><?= esc($l['authors']) ?></div><?php endif; ?></td>
                    <td><?= esc($l['inventory_no']) ?></td>
                    <td><?= member_link($l, true) ?></td>
                    <td>
                        <?php if ($view === 'history'): ?>
                            <?= loan_state_badge($state) ?>
                        <?php elseif ($view === 'reserved'): ?>
                            <?= esc(format_date($l['pickup_until'])) ?>
                        <?php else: ?>
                            <?= esc(format_date($l['due_at'])) ?> <?= $state === 'overdue' ? loan_state_badge('overdue') : '' ?>
                        <?php endif; ?>
                    </td>
                    <?php if ($view === 'history'): ?><td><?= esc(format_date($l['returned_at'])) ?></td><?php endif; ?>
                    <?php if ($admin && $view !== 'history'): ?>
                        <td class="right nowrap">
                            <?php if ($l['status'] === 'reserved'): ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'hand_over', 'loanId' => (int) $l['id'], 'label' => t('Hand over'), 'class' => 'btn-primary']) ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'cancel', 'loanId' => (int) $l['id'], 'label' => t('Cancel'),
                                    'confirm' => t('Cancel this reservation?'), 'confirmButton' => t('Cancel reservation')]) ?>
                            <?php else: ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'return', 'loanId' => (int) $l['id'], 'label' => t('Return'), 'class' => 'btn-primary']) ?>
                                <?= view_cell(LoanButtonCell::class, ['action' => 'extend', 'loanId' => (int) $l['id'], 'label' => t('Extend')]) ?>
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
    <span class="muted small" role="status"><?= esc(t('{count} entries', ['count' => $total])) ?></span>
    <?= $pagination ?>
</div>
<?= $this->endSection() ?>
