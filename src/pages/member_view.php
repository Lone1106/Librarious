<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Member details (read-only). Clicking a member anywhere opens this page; editing only via the "Edit" button.
$member = find_member((int)query('id'));
if (!$member) {
    flash('error', t('Member not found.'));
    redirect('members');
}
$id = (int)$member['id'];
$admin = is_admin();
$fields = member_fields();

// Reveal the full IBAN (administrators only – read-only users can't send forms here, see index.php). Logged.
$revealedIban = null;
if (is_post() && post('action') === 'reveal_iban' && $member['iban']) {
    $revealedIban = decrypt_value($member['iban']);
    audit('member.iban_viewed', 'member', $id, member_name($member));
}

// Library account (administrators only)
if (is_post() && post('action') === 'invite' && !$member['anonymised_at']) {
    [$ok, $message] = invite_member($member);
    flash($ok ? 'success' : 'error', $message);
    redirect('member_view', ['id' => $id]);
}
if (is_post() && post('action') === 'revoke') {
    revoke_member_access($member);
    flash('success', t('Access removed. Open reservations have been cancelled.'));
    redirect('member_view', ['id' => $id]);
}

$account = member_account($id);
$accountState = member_account_state($account);
$openLoans = member_loans($id, true);
$pastLoans = member_loans($id, false, 10);

$editable = $admin && !$member['anonymised_at'];
$history = $admin ? audit_entries(10, 0, 'member', $id) : [];

layout_header(member_name($member), 'members');
?>
<div class="toolbar">
    <div class="member-meta">
        <?php if ($member['member_no'] !== null && $member['member_no'] !== ''): ?>
            <span class="muted"><?= e(t('Member no.')) ?> <?= e($member['member_no']) ?></span>
        <?php endif; ?>
        <span class="badge badge-<?= e($member['status']) ?>"><?= e(status_label($member['status'])) ?></span>
    </div>
    <div class="actions">
        <a href="<?= e(url('members')) ?>" class="btn btn-ghost"><?= e(t('Back to the list')) ?></a>
        <?php if ($editable): ?>
            <a href="<?= e(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= e(t('Edit')) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($member['anonymised_at']): ?>
    <div class="alert alert-info" role="status">
        <?= e(t('This member was anonymised on {date}. Personal data has been erased.', ['date' => format_date($member['anonymised_at'])])) ?>
    </div>
<?php elseif ($admin && member_retention_due($member)): ?>
    <div class="alert alert-info" role="status">
        <?= e(t('This member left more than {years} year(s) ago. Unless there is a legal reason to keep the data (e.g. tax records), it should be anonymised.', ['years' => retention_years()])) ?>
    </div>
<?php endif; ?>

<section class="card card-form" aria-label="<?= e(t('Member details')) ?>">
    <?php foreach (member_sections() as [$title, $description, $keys]):
        // Internal fields (notes) only for administrators
        $keys = array_filter($keys, fn($k) => $admin || empty($fields[$k]['admin_only']));
        if (!$keys) continue; ?>
        <div class="form-section">
            <div class="form-section-head"><h2><?= e($title) ?></h2></div>
            <dl class="detail-list">
                <?php foreach ($keys as $key): $f = $fields[$key]; $v = (string)($member[$key] ?? ''); ?>
                    <div class="<?= $f['type'] === 'textarea' || ($f['span'] ?? 6) === 12 ? 'wide' : '' ?>">
                        <dt<?= !empty($f['hide_label']) ? ' class="visually-hidden"' : '' ?>><?= e($f['label']) ?></dt>
                        <dd><?php
                            if ($v === '') {
                                echo '<span class="muted">–</span>';
                            } elseif ($f['type'] === 'iban') {
                                echo '<span class="iban-current"><span class="iban-value">'
                                   . e($revealedIban !== null ? iban_format($revealedIban) : member_iban_masked($member)) . '</span>';
                                if ($admin && $revealedIban === null) {
                                    echo '<button type="submit" form="reveal-iban" class="btn btn-sm">' . e(t('Show'))
                                       . '<span class="visually-hidden"> ' . e(t('full IBAN')) . '</span></button>';
                                }
                                echo '</span>';
                            } elseif ($key === 'status') {
                                echo '<span class="badge badge-' . e($v) . '">' . e(status_label($v)) . '</span>';
                            } elseif ($f['type'] === 'date') {
                                echo e(format_date($v));
                            } elseif ($f['type'] === 'email') {
                                echo '<a href="mailto:' . e($v) . '">' . e($v) . '</a>';
                            } elseif ($f['type'] === 'tel') {
                                echo '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $v)) . '">' . e($v) . '</a>';
                            } else {
                                echo nl2br(e($v));
                            }
                        ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </div>
    <?php endforeach; ?>
    <div class="form-actions bar">
        <?php if ($editable): ?>
            <a href="<?= e(url('member_edit', ['id' => $id])) ?>" class="btn btn-primary"><?= e(t('Edit')) ?><span class="visually-hidden">: <?= e(member_name($member)) ?></span></a>
        <?php endif; ?>
        <a href="<?= e(url('members')) ?>" class="btn btn-ghost"><?= e(t('Back to the list')) ?></a>
        <span class="form-meta push-right"><?= e(t('Created {created} · Updated {updated}', [
            'created' => format_datetime($member['created_at']), 'updated' => format_datetime($member['updated_at'])])) ?></span>
    </div>
</section>

<section class="card card-form" aria-labelledby="loans-title">
    <h2 id="loans-title"><?= e(t('Loans')) ?></h2>
    <?php if (!$openLoans && !$pastLoans): ?>
        <p class="muted"><?= e(t('No loans yet.')) ?></p>
    <?php else: ?>
        <div class="table-scroll" role="region" aria-labelledby="loans-title" tabindex="0">
        <table class="table">
            <thead><tr>
                <th scope="col"><?= e(t('Book')) ?></th>
                <th scope="col"><?= e(t('Inventory no.')) ?></th>
                <th scope="col"><?= e(t('Status')) ?></th>
                <th scope="col"><?= e(t('Date')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach (array_merge($openLoans, $pastLoans) as $l): $state = loan_state($l); ?>
                <tr>
                    <td><a href="<?= e(title_url((int)$l['title_id'])) ?>"><?= e(title_label($l)) ?></a></td>
                    <td><?= e($l['inventory_no']) ?></td>
                    <td><?= loan_state_badge($state) ?></td>
                    <td><?= e(match ($l['status']) {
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
    <?php if ($admin && !$member['anonymised_at'] && member_can_borrow($member)): ?>
        <p class="muted small mt"><?= e(t('To lend a book, open it in the catalogue (or scan its ISBN into the search).')) ?></p>
    <?php endif; ?>
</section>

<?php if ($admin && !$member['anonymised_at']): ?>
<section class="card card-form" aria-labelledby="account-title">
    <h2 id="account-title"><?= e(t('Library account')) ?></h2>
    <p class="muted small"><?= e(t('With an account, the member can sign in to browse the catalogue, reserve books and see their loans.')) ?></p>
    <dl class="info-list">
        <dt><?= e(t('Status')) ?></dt>
        <dd><?= match ($accountState) {
            'none'    => '<span class="badge">' . e(t('No account')) . '</span>',
            'invited' => '<span class="badge badge-reserved">' . e(t('Invited')) . '</span> <span class="muted small">' . e(t('waiting for the member to choose a password')) . '</span>',
            'expired' => '<span class="badge badge-warn">' . e(t('Invitation expired')) . '</span>',
            'active'  => '<span class="badge badge-available">' . e(t('Active')) . '</span>',
            'staff'   => '<span class="badge badge-passive">' . e(t('Linked to a staff account')) . '</span> ' . e($account['name']),
        } ?></dd>
        <?php if ($account): ?>
            <dt><?= e(t('Sign-in address')) ?></dt><dd><?= e($account['email']) ?></dd>
            <dt><?= e(t('Last login')) ?></dt><dd><?= e(format_datetime($account['last_login_at'])) ?></dd>
        <?php endif; ?>
    </dl>
    <div class="form-actions">
        <?php if ($accountState !== 'staff' && member_can_borrow($member)): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="invite">
                <button type="submit" class="btn btn-primary"><?= e(match ($accountState) {
                    'none' => t('Send invitation'), 'active' => t('Send new password link'), default => t('Send invitation again') }) ?></button>
            </form>
        <?php elseif ($accountState === 'none'): ?>
            <span class="muted small"><?= e(t('Former members cannot get an account.')) ?></span>
        <?php endif; ?>
        <?php if ($account): ?>
            <form method="post" data-confirm="<?= e(t('Remove the library access of {name}? Open reservations will be cancelled.', ['name' => member_name($member)])) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="revoke">
                <button type="submit" class="btn btn-danger"><?= e($accountState === 'staff' ? t('Unlink') : t('Remove access')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($admin && $member['iban']): ?>
    <form method="post" id="reveal-iban" hidden>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reveal_iban">
    </form>
<?php endif; ?>

<?php if ($history): ?>
    <section class="card card-form" aria-labelledby="history-title">
        <h2 id="history-title"><?= e(t('History')) ?></h2>
        <?php render_audit_list($history, false); ?>
    </section>
<?php endif; ?>
<?php layout_footer();
