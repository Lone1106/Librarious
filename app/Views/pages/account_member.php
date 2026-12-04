<?php
/**
 * The account of a member: shown only – name and address are managed by the library.
 *
 * @var array $me  the signed-in user
 */
?>
<?= $this->extend(reader_mode() ? 'layouts/reader' : 'layouts/staff') ?>
<?= $this->section('content') ?>
<section class="card card-form" aria-labelledby="account-title">
    <h2 id="account-title"><?= esc(t('Account')) ?></h2>
    <dl class="info-list">
        <dt><?= esc(t('Name')) ?></dt><dd><?= esc($me['name']) ?></dd>
        <dt><?= esc(t('E-mail')) ?></dt><dd><?= esc($me['email']) ?></dd>
    </dl>
    <p class="muted small"><?= esc(t('You sign in with this e-mail address. Your name and e-mail address are managed by the library – to change them, please contact the library.')) ?></p>
</section>
<?= $this->endSection() ?>
