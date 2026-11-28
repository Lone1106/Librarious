<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

$today = date('Y-m-d');
$stats = db()->query("SELECT
    (SELECT COUNT(*) FROM titles) AS titles,
    (SELECT COUNT(*) FROM copies) AS copies,
    (SELECT COUNT(*) FROM loans WHERE status = 'lent') AS lent,
    (SELECT COUNT(*) FROM loans WHERE status = 'reserved') AS reserved,
    (SELECT COUNT(*) FROM loans WHERE status = 'lent' AND due_at < " . db()->quote($today) . ") AS overdue,
    (SELECT COUNT(*) FROM members WHERE deleted_at IS NULL AND anonymised_at IS NULL AND status != 'former') AS members")->fetch();

$loanList = function (string $where, string $order): array {
    return db()->query("SELECT l.*, c.inventory_no, c.title_id, t.title, t.subtitle, m.first_name, m.last_name, m.anonymised_at
        FROM loans l JOIN copies c ON c.id = l.copy_id JOIN titles t ON t.id = c.title_id LEFT JOIN members m ON m.id = l.member_id
        WHERE $where ORDER BY $order LIMIT 8")->fetchAll();
};
$pickups = $loanList("l.status = 'reserved'", 'l.pickup_until, l.id');
$overdue = $loanList("l.status = 'lent' AND l.due_at < " . db()->quote($today), 'l.due_at, l.id');
$recentBooks = db()->query('SELECT t.*, ' . title_count_columns() . ' FROM titles t ORDER BY t.id DESC LIMIT 6')->fetchAll();

$missingPrivacyCount = (int)db()->query("SELECT COUNT(*) FROM members WHERE deleted_at IS NULL AND privacy_accepted_at IS NULL AND status != 'former'")->fetchColumn();

$retentionDue = is_admin() ? retention_due_count() : 0;

// Is the data folder inside the web root? Then the admin's browser checks that the database can't be downloaded
// (it can, if the web server ignores the .htaccess files) – see assets/js/exposure.js
$dataUrl = is_admin() && str_starts_with(DATA_DIR . '/', APP_ROOT . '/')
    ? implode('/', array_map('rawurlencode', explode('/', substr(DATA_DIR, strlen(APP_ROOT) + 1)))) . '/librarious.sqlite'
    : null;

layout_header(t('Dashboard'), 'dashboard');
?>
<?php if ($dataUrl): ?>
    <div class="alert alert-error" role="alert" data-exposure-check="<?= e($dataUrl) ?>" hidden>
        <strong><?= e(t('Security warning: the database can be downloaded from the internet.')) ?></strong>
        <?= t('Your web server ignores the {htaccess} files that protect the folder {folder}. Set {key} in {file} to a folder outside the web root and move {db} and {keyfile} there.', [
            'htaccess' => '<code>.htaccess</code>', 'folder' => '<code>' . e(dirname($dataUrl)) . '/</code>', 'key' => '<code>data_dir</code>',
            'file' => '<code>config.php</code>', 'db' => '<code>librarious.sqlite</code>', 'keyfile' => '<code>encryption.key</code>']) ?>
    </div>
<?php endif; ?>
<?php if ($retentionDue): ?>
    <div class="alert alert-warning row-between" role="status">
        <span><?= e(t('{count} former member(s) left more than {years} year(s) ago – their data should be anonymised.', ['count' => $retentionDue, 'years' => retention_years()])) ?></span>
        <a class="btn btn-sm" href="<?= e(url('members', ['retention' => 'due'])) ?>"><?= e(t('Review')) ?></a>
    </div>
<?php endif; ?>
<div class="stats">
    <a class="stat" href="<?= e(url('books')) ?>">
        <span class="stat-value"><?= (int)$stats['titles'] ?></span><span class="stat-label"><?= e(t('Books')) ?> · <?= e(t('{n} copies', ['n' => (int)$stats['copies']])) ?></span>
    </a>
    <a class="stat" href="<?= e(url('loans', ['view' => 'lent'])) ?>">
        <span class="stat-value"><?= (int)$stats['lent'] ?></span><span class="stat-label"><?= e(t('Lent')) ?></span>
    </a>
    <a class="stat" href="<?= e(url('loans', ['view' => 'reserved'])) ?>">
        <span class="stat-value"><?= (int)$stats['reserved'] ?></span><span class="stat-label"><?= e(t('Waiting for pickup')) ?></span>
    </a>
    <a class="stat<?= $stats['overdue'] ? ' stat-alert' : '' ?>" href="<?= e(url('loans', ['view' => 'overdue'])) ?>">
        <span class="stat-value"><?= (int)$stats['overdue'] ?></span><span class="stat-label"><?= e(t('Overdue')) ?></span>
    </a>
    <a class="stat" href="<?= e(url('members')) ?>">
        <span class="stat-value"><?= (int)$stats['members'] ?></span><span class="stat-label"><?= e(t('Active members')) ?></span>
    </a>
</div>

<?php
/** Short loan table for the dashboard. */
$renderLoans = function (array $loans, string $dateKey, string $empty): void {
    if (!$loans) {
        echo '<p class="muted">' . e($empty) . '</p>';
        return;
    } ?>
    <table class="table">
        <?php foreach ($loans as $l): ?>
            <tr>
                <td><a href="<?= e(title_url((int)$l['title_id'])) ?>"><?= e($l['title']) ?></a> <span class="muted small"><?= e(t('no. {no}', ['no' => $l['inventory_no']])) ?></span></td>
                <td><?php if ($l['member_id']): ?><a href="<?= e(member_url((int)$l['member_id'])) ?>"><?= e($l['anonymised_at'] ? t('Anonymised member') : $l['last_name'] . ', ' . $l['first_name']) ?></a><?php endif; ?></td>
                <td class="muted small right"><?= e(format_date($l[$dateKey])) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php };
?>
<div class="grid-2">
    <section class="card">
        <div class="row-between card-head">
            <h2><?= e(t('Waiting for pickup')) ?></h2>
            <?php if ($stats['reserved']): ?><a class="btn btn-sm" href="<?= e(url('loans', ['view' => 'reserved'])) ?>"><?= e(t('Show all')) ?></a><?php endif; ?>
        </div>
        <?php $renderLoans($pickups, 'pickup_until', t('No reservations waiting.')); ?>
    </section>

    <section class="card">
        <div class="row-between card-head">
            <h2><?= e(t('Overdue')) ?> <?php if ($stats['overdue']): ?><span class="badge badge-overdue"><?= (int)$stats['overdue'] ?></span><?php endif; ?></h2>
            <?php if ($stats['overdue']): ?><a class="btn btn-sm" href="<?= e(url('loans', ['view' => 'overdue'])) ?>"><?= e(t('Show all')) ?></a><?php endif; ?>
        </div>
        <?php $renderLoans($overdue, 'due_at', t('No overdue books.')); ?>
    </section>

    <section class="card">
        <div class="row-between card-head">
            <h2><?= e(t('Recently added books')) ?></h2>
            <?php if (is_admin()): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('book_edit')) ?>"><span aria-hidden="true">+</span> <?= e(t('Add book')) ?></a>
            <?php endif; ?>
        </div>
        <?php if (!$recentBooks): ?>
            <p class="muted"><?= e(t('The catalogue is still empty.')) ?></p>
        <?php else: ?>
            <ul class="mini-books">
                <?php foreach ($recentBooks as $b): ?>
                    <li><a href="<?= e(title_url((int)$b['id'])) ?>"><?= book_cover($b) ?><span><?= e($b['title']) ?></span></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="row-between card-head">
            <h2><?= e(t('Members')) ?></h2>
            <?php if (is_admin()): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('member_edit')) ?>"><span aria-hidden="true">+</span> <?= e(t('New member')) ?></a>
            <?php endif; ?>
        </div>
        <?php if ($missingPrivacyCount): ?>
            <p><span class="badge badge-warn"><?= $missingPrivacyCount ?></span> <?= e(t('Privacy policy missing')) ?>
                <a class="small" href="<?= e(url('members', ['privacy' => 'missing'])) ?>"><?= e(t('Show all')) ?></a></p>
        <?php else: ?>
            <p class="muted"><?= e(t('All members have accepted the privacy policy.')) ?></p>
        <?php endif; ?>
        <p class="muted small"><?= e(t('Invite members from their page so they can reserve books online.')) ?></p>
    </section>
</div>
<?php layout_footer();
