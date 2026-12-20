<?php
/**
 * @var bool        $staff  true: staff sign-in with password
 * @var string|null $error
 * @var string      $email
 */
?>
<?= $this->extend('layouts/auth') ?>
<?= $this->section('content') ?>
<?php if (! $staff): ?>
    <p class="muted"><?= esc(t('Enter your e-mail address. We will send you a code to sign in – no password needed.')) ?></p>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= esc($error) ?></div><?php endif; ?>
<form method="post" data-test-allowed class="stack" action="<?= esc($staff ? url('login', ['mode' => 'password']) : url('login')) ?>">
    <?= csrf_field() ?>
    <div class="field">
        <label for="email"><?= esc(t('E-mail')) ?></label>
        <input id="email" type="email" name="email" value="<?= esc($email) ?>" required autofocus autocomplete="<?= $staff ? 'username' : 'email' ?>">
    </div>
    <?php if ($staff): ?>
        <div class="field">
            <label for="password"><?= esc(t('Password')) ?></label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
        </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary btn-block"><?= esc($staff ? t('Continue') : t('Send login code')) ?></button>
</form>
<p class="small mt auth-switch">
    <?php if ($staff): ?>
        <a href="<?= esc(url('login')) ?>"><?= esc(t('Members: sign in with an e-mail code')) ?></a>
    <?php else: ?>
        <a href="<?= esc(url('login', ['mode' => 'password'])) ?>"><?= esc(t('Staff: sign in with password')) ?></a>
    <?php endif; ?>
</p>
<?php if (config('Librarious')->testMode): // test version: the demo accounts (README → Test version to share) ?>
    <p class="small muted test-login-hint">
        <?= $staff
            ? esc(t('Test version – administrator: {email}, password {password}', ['email' => 'login@admin.de', 'password' => 'Admin12345']))
            : esc(t('Test version – member: {email}, the code appears on screen', ['email' => 'login@user.de'])) ?>
    </p>
<?php endif; ?>
<?= $this->endSection() ?>
