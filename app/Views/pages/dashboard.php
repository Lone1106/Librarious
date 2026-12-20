<?php
/**
 * @var bool        $admin
 * @var array       $stats                titles, lent, reserved, overdue, members
 * @var list<array> $pickups
 * @var list<array> $overdue
 * @var list<array> $recentBooks
 * @var int         $missingPrivacyCount
 * @var int         $retentionDue
 * @var array|null  $exposure             addresses of the private files ('data' may be null), see Dashboard::exposureCheckUrls()
 */

use App\Cells\LoanTableCell;
use App\Models\MemberModel;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<?php if ($exposure['data'] ?? null): ?>
    <div class="alert alert-error" role="alert" data-exposure-check="<?= esc($exposure['data']) ?>" hidden>
        <strong><?= esc(t('Security warning: the database can be downloaded from the internet.')) ?></strong>
        <?= t('Your web server ignores the {htaccess} files that protect the folder {folder}. Set the web root (document root) of your domain to the folder {public} of the app – or set {key} in {file} to a folder outside the web root and move {db} there.', [
            'htaccess' => '<code>.htaccess</code>', 'folder' => '<code>' . esc(dirname(rawurldecode($exposure['data']))) . '/</code>', 'public' => '<code>public/</code>',
            'key'      => '<code>librarious.dataDir</code>', 'file' => '<code>.env</code>', 'db' => '<code>librarious.sqlite</code>']) ?>
    </div>
<?php endif; ?>
<?php if ($exposure['env'] ?? null): ?>
    <div class="alert alert-error" role="alert" data-exposure-check="<?= esc($exposure['env']) ?>" hidden>
        <strong><?= esc(t('Security warning: the configuration file {file} can be downloaded from the internet.', ['file' => '.env'])) ?></strong>
        <?= t('It contains the key for the IBANs and the mail password. Your web server ignores the {htaccess} files that protect the app – set the web root (document root) of your domain to the folder {public} of the app. Then change the mail password: it may have been read.', [
            'htaccess' => '<code>.htaccess</code>', 'public' => '<code>public/</code>']) ?>
    </div>
<?php endif; ?>
<?php if ($retentionDue): ?>
    <div class="alert alert-warning row-between" role="status">
        <span><?= esc(t('{count} former member(s) left more than {years} year(s) ago – their data should be anonymised.', ['count' => $retentionDue, 'years' => MemberModel::retentionYears()])) ?></span>
        <a class="btn btn-sm" href="<?= esc(url('members', ['retention' => 'due'])) ?>"><?= esc(t('Review')) ?></a>
    </div>
<?php endif; ?>
<div class="stats">
    <a class="stat" href="<?= esc(url('books')) ?>">
        <span class="stat-value"><?= (int) $stats['titles'] ?></span><span class="stat-label"><?= esc(t('Books')) ?></span>
    </a>
    <a class="stat" href="<?= esc(url('loans', ['view' => 'lent'])) ?>">
        <span class="stat-value"><?= (int) $stats['lent'] ?></span><span class="stat-label"><?= esc(t('Lent')) ?></span>
    </a>
    <a class="stat" href="<?= esc(url('loans', ['view' => 'reserved'])) ?>">
        <span class="stat-value"><?= (int) $stats['reserved'] ?></span><span class="stat-label"><?= esc(t('Waiting for pickup')) ?></span>
    </a>
    <a class="stat<?= $stats['overdue'] ? ' stat-alert' : '' ?>" href="<?= esc(url('loans', ['view' => 'overdue'])) ?>">
        <span class="stat-value"><?= (int) $stats['overdue'] ?></span><span class="stat-label"><?= esc(t('Overdue')) ?></span>
    </a>
</div>

<div class="grid-2">
    <section class="card">
        <div class="row-between card-head">
            <h2><?= esc(t('Waiting for pickup')) ?></h2>
            <?php if ($stats['reserved']): ?><a class="btn btn-sm" href="<?= esc(url('loans', ['view' => 'reserved'])) ?>"><?= esc(t('Show all')) ?></a><?php endif; ?>
        </div>
        <?= view_cell(LoanTableCell::class, ['loans' => $pickups, 'dateKey' => 'pickup_until', 'empty' => t('No reservations waiting.')]) ?>
    </section>

    <section class="card dash-overdue">
        <div class="row-between card-head">
            <h2><?= esc(t('Overdue')) ?> <?php if ($stats['overdue']): ?><span class="badge badge-overdue"><?= (int) $stats['overdue'] ?></span><?php endif; ?></h2>
            <?php if ($stats['overdue']): ?><a class="btn btn-sm" href="<?= esc(url('loans', ['view' => 'overdue'])) ?>"><?= esc(t('Show all')) ?></a><?php endif; ?>
        </div>
        <?= view_cell(LoanTableCell::class, ['loans' => $overdue, 'dateKey' => 'due_at', 'empty' => t('No overdue books.')]) ?>
    </section>

    <section class="card">
        <div class="row-between card-head">
            <h2><?= esc(t('Recently added books')) ?></h2>
            <?php if ($admin): ?>
                <a class="btn btn-primary btn-sm" href="<?= esc(url('book_edit')) ?>"><span aria-hidden="true">+</span> <?= esc(t('Add book')) ?></a>
            <?php endif; ?>
        </div>
        <?php if (! $recentBooks): ?>
            <p class="muted"><?= esc(t('The catalogue is still empty.')) ?></p>
        <?php else: ?>
            <ul class="mini-books">
                <?php foreach ($recentBooks as $b): ?>
                    <li><a href="<?= esc(title_url((int) $b['id'])) ?>"><?= book_cover($b) ?><span><?= esc($b['title']) ?></span></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="row-between card-head">
            <h2><?= esc(t('Members')) ?></h2>
            <?php if ($admin): ?>
                <a class="btn btn-primary btn-sm" href="<?= esc(url('member_edit')) ?>"><span aria-hidden="true">+</span> <?= esc(t('New member')) ?></a>
            <?php endif; ?>
        </div>
        <a class="card-figure" href="<?= esc(url('members')) ?>">
            <span class="stat-value"><?= (int) $stats['members'] ?></span> <span class="stat-label"><?= esc(t('Active members')) ?></span>
        </a>
        <?php if ($missingPrivacyCount): ?>
            <p><span class="badge badge-warn"><?= $missingPrivacyCount ?></span> <?= esc(t('Privacy policy missing')) ?>
                <a class="small" href="<?= esc(url('members', ['privacy' => 'missing'])) ?>"><?= esc(t('Show all')) ?></a></p>
        <?php else: ?>
            <p class="muted"><?= esc(t('All members have accepted the privacy policy.')) ?></p>
        <?php endif; ?>
        <p class="muted small"><?= esc(t('Invite members from their page so they can reserve books online.')) ?></p>
    </section>
</div>
<?= $this->endSection() ?>
