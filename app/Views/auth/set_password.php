<?= $this->extend('layouts/auth') ?>
<?= $this->section('content') ?>
<p><?= esc(t('You no longer need a password for the library. Sign in with your e-mail address – we send you a code each time.')) ?></p>
<a class="btn btn-primary btn-block" href="<?= esc(url('login')) ?>"><?= esc(t('Sign in')) ?></a>
<?= $this->endSection() ?>
