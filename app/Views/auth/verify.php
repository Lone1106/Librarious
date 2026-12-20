<?php
/**
 * @var bool        $memberLogin  members: no hint whether the address has an account
 * @var string      $email        as entered (members) or masked (staff)
 * @var string|null $error
 * @var string      $backToLogin
 */

use App\Libraries\Auth;

?>
<?= $this->extend('layouts/auth') ?>
<?= $this->section('content') ?>
<?php if ($memberLogin): ?>
    <p class="muted" id="code-hint"><?= t('If {email} belongs to a library account, we have sent a 6-digit code to it. It is valid for {minutes} minutes.', [
        'email' => '<strong>' . esc($email) . '</strong>', 'minutes' => intdiv(Auth::CODE_TTL, 60)]) ?></p>
<?php else: ?>
    <p class="muted" id="code-hint"><?= t('We sent a 6-digit code to {email}. It is valid for {minutes} minutes.', [
        'email' => '<strong>' . esc($email) . '</strong>', 'minutes' => intdiv(Auth::CODE_TTL, 60)]) ?></p>
<?php endif; ?>
<?php if (ENVIRONMENT === 'development' && ! test_mode()): // a test version sends no e-mails: the code shows on the page ?>
    <div class="alert alert-info">DDEV: <code>ddev launch -m</code> → Mailpit</div>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert" id="code-error"><?= esc($error) ?></div><?php endif; ?>
<form method="post" data-test-allowed class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="code"><?= esc(t('Login code')) ?></label>
        <input id="code" name="code" class="code-input" aria-describedby="code-hint<?= $error ? ' code-error' : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?> inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
               autocomplete="one-time-code" required autofocus placeholder="000000">
    </div>
    <?php if ($memberLogin): ?>
        <label class="checkbox">
            <input type="checkbox" name="remember" value="1">
            <?= esc(t('Stay signed in on this device for {days} days', ['days' => Auth::REMEMBER_DAYS])) ?>
        </label>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary btn-block"><?= esc(t('Sign in')) ?></button>
</form>
<?php if ($memberLogin): ?>
    <p class="muted small mt"><?= esc(t('No code? Check the address and your spam folder. Your e-mail address must be registered with the library – ask the library to invite you.')) ?></p>
<?php endif; ?>
<div class="row-between small mt auth-links">
    <form method="post" data-test-allowed>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="link-button"><?= esc(t('Send new code')) ?></button>
    </form>
    <a href="<?= esc($backToLogin) ?>"><?= esc(t('Back to sign in')) ?></a>
</div>
<?= $this->endSection() ?>
