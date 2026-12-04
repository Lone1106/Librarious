<?php
/**
 * Member details (read-only), loans, library account and history.
 *
 * @var array       $member
 * @var int         $id
 * @var bool        $admin
 * @var array       $fields        MemberModel::fields()
 * @var string|null $revealedIban  full IBAN after "Show" (logged)
 * @var array|null  $account       linked sign-in account
 * @var string      $accountState  none, invited, active or staff
 * @var list<array> $openLoans
 * @var list<array> $pastLoans
 * @var bool        $editable
 * @var list<array> $history       change log entries about the member
 */

use App\Libraries\Iban;
use App\Models\MemberModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<div class="toolbar">
    <div class="member-meta">
        <?php if ($member['member_no'] !== null && $member['member_no'] !== ''): ?>
            <span class="muted"><?= esc(t('Member no.')) ?> <?= esc($member['member_no']) ?></span>
        <?php endif; ?>
        <span class="badge badge-<?= esc($member['status']) ?>"><?= esc(status_label($member['status'])) ?></span>
    </div>
    <div class="actions">
        <a href="<?= esc(url('members')) ?>" class="btn btn-ghost"><?= esc(t('Back to the list')) ?></a>
        <?php if ($editable): ?>
            <a href="<?= esc(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= esc(t('Edit')) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($member['anonymised_at']): ?>
    <div class="alert alert-info" role="status">
        <?= esc(t('This member was anonymised on {date}. Personal data has been erased.', ['date' => format_date($member['anonymised_at'])])) ?>
    </div>
<?php elseif ($admin && MemberModel::retentionDue($member)): ?>
    <div class="alert alert-info" role="status">
        <?= esc(t('This member left more than {years} year(s) ago. Unless there is a legal reason to keep the data (e.g. tax records), it should be anonymised.', ['years' => MemberModel::retentionYears()])) ?>
    </div>
<?php endif; ?>

<section class="card card-form" aria-label="<?= esc(t('Member details')) ?>">
    <?php foreach (MemberModel::sections() as [$title, $description, $keys]):
        // Internal fields (notes) only for administrators
        $keys = array_filter($keys, fn($k) => $admin || empty($fields[$k]['admin_only']));
        if (! $keys) continue; ?>
        <div class="form-section">
            <div class="form-section-head"><h2><?= esc($title) ?></h2></div>
            <dl class="detail-list">
                <?php foreach ($keys as $key): $f = $fields[$key]; $v = (string)($member[$key] ?? ''); ?>
                    <div class="<?= $f['type'] === 'textarea' || ($f['span'] ?? 6) === 12 ? 'wide' : '' ?>">
                        <dt<?= !empty($f['hide_label']) ? ' class="visually-hidden"' : '' ?>><?= esc($f['label']) ?></dt>
                        <dd><?php
                            if ($v === '') {
                                echo '<span class="muted">–</span>';
                            } elseif ($f['type'] === 'iban') {
                                echo '<span class="iban-current"><span class="iban-value">'
                                   . esc($revealedIban !== null ? Iban::format($revealedIban) : member_iban_masked($member)) . '</span>';
                                if ($admin && $revealedIban === null) {
                                    echo '<button type="submit" form="reveal-iban" class="btn btn-sm">' . esc(t('Show'))
                                       . '<span class="visually-hidden"> ' . esc(t('full IBAN')) . '</span></button>';
                                }
                                echo '</span>';
                            } elseif ($key === 'status') {
                                echo '<span class="badge badge-' . esc($v) . '">' . esc(status_label($v)) . '</span>';
                            } elseif ($f['type'] === 'date') {
                                echo esc(format_date($v));
                            } elseif ($f['type'] === 'email') {
                                echo '<a href="mailto:' . esc($v) . '">' . esc($v) . '</a>';
                            } elseif ($f['type'] === 'tel') {
                                echo '<a href="tel:' . esc(preg_replace('/[^0-9+]/', '', $v)) . '">' . esc($v) . '</a>';
                            } else {
                                echo nl2br(esc($v));
                            }
                        ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    <?php endforeach; ?>
    <div class="form-actions bar">
        <?php if ($editable): ?>
            <a href="<?= esc(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= esc(t('Edit')) ?><span class="visually-hidden">: <?= esc(member_name($member)) ?></span></a>
        <?php endif; ?>
        <a href="<?= esc(url('members')) ?>" class="btn btn-ghost"><?= esc(t('Back to the list')) ?></a>
        <span class="form-meta push-right"><?= esc(t('Created {created} · Updated {updated}', [
            'created' => format_datetime($member['created_at']), 'updated' => format_datetime($member['updated_at'])])) ?></span>
    </div>
</section>

<section class="card card-form" aria-labelledby="loans-title">
    <h2 id="loans-title"><?= esc(t('Loans')) ?></h2>
    <?php if (! $openLoans && !$pastLoans): ?>
        <p class="muted"><?= esc(t('No loans yet.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="loans-title" tabindex="0">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= esc(t('Book')) ?></th>
                <th scope="col"><?= esc(t('Inventory no.')) ?></th>
                <th scope="col"><?= esc(t('Status')) ?></th>
                <th scope="col"><?= esc(t('Date')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach (array_merge($openLoans, $pastLoans) as $l): $state = loan_state($l); ?>
                <tr>
                    <td><a href="<?= esc(title_url((int) $l['title_id'])) ?>"><?= esc(title_label($l)) ?></a></td>
                    <td><?= esc($l['inventory_no']) ?></td>
                    <td><?= loan_state_badge($state) ?></td>
                    <td><?= esc(match ($l['status']) {
                        'reserved' => t('pick up by {date}', ['date' => format_date($l['pickup_until'])]),
                        'lent'     => t('due {date}', ['date' => format_date($l['due_at'])]),
                        default    => format_date($l['returned_at'] ?? $l['lent_at'] ?? $l['reserved_at']),
                    }) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
    <?php if ($admin && !$member['anonymised_at'] && MemberModel::canBorrow($member)): ?>
        <p class="muted small mt"><?= esc(t('To lend a book, open it in the catalogue (or scan its ISBN into the search).')) ?></p>
    <?php endif; ?>
</section>

<?php if ($admin && !$member['anonymised_at']): ?>
<section class="card card-form" aria-labelledby="account-title">
    <h2 id="account-title"><?= esc(t('Library account')) ?></h2>
    <p class="muted small"><?= esc(t('With an account, the member can sign in to browse the catalogue, reserve books and see their loans.')) ?></p>
    <dl class="info-list">
        <dt><?= esc(t('Status')) ?></dt>
        <dd><?= match ($accountState) {
            'none'    => '<span class="badge">' . esc(t('No account')) . '</span>',
            'invited' => '<span class="badge badge-reserved">' . esc(t('Invited')) . '</span> <span class="muted small">' . esc(t('has not signed in yet')) . '</span>',
            'active'  => '<span class="badge badge-available">' . esc(t('Active')) . '</span>',
            'staff'   => '<span class="badge badge-passive">' . esc(t('Linked to a staff account')) . '</span> ' . esc($account['name']),
        } ?></dd>
        <?php if ($account): ?>
            <dt><?= esc(t('Sign-in address')) ?></dt><dd><?= esc($account['email']) ?></dd>
            <dt><?= esc(t('Last login')) ?></dt><dd><?= esc(format_datetime($account['last_login_at'])) ?></dd>
        <?php endif; ?>
    </dl>
    <div class="form-actions">
        <?php if (in_array($accountState, ['none', 'invited'], true) && MemberModel::canBorrow($member)): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="invite">
                <button type="submit" class="btn btn-primary"><?= esc($accountState === 'none' ? t('Send invitation') : t('Send invitation again')) ?></button>
            </form>
        <?php elseif ($accountState === 'none'): ?>
            <span class="muted small"><?= esc(t('Former members cannot get an account.')) ?></span>
        <?php endif; ?>
        <?php if ($account): ?>
            <form method="post" data-confirm="<?= esc(t('Remove the library access of {name}? Open reservations will be cancelled.', ['name' => member_name($member)])) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="revoke">
                <button type="submit" class="btn btn-danger"><?= esc($accountState === 'staff' ? t('Unlink') : t('Remove access')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($admin && $member['iban']): ?>
    <form method="post" id="reveal-iban" data-test-allowed hidden>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reveal_iban">
    </form>
<?php endif; ?>

<?php if ($history): ?>
    <section class="card card-form" aria-labelledby="history-title">
        <h2 id="history-title"><?= esc(t('History')) ?></h2>
        <?= view_cell(\App\Cells\AuditListCell::class, ['entries' => $history, 'showEntity' => false]) ?>
    </section>
<?php endif; ?>
<?= $this->endSection() ?>
