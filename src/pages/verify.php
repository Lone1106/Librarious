<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Step 2 of signing in: enter the code sent by e-mail (staff after their password, members right away).

if (current_user()) {
    redirect(home_page());
}
if (!has_pending_login()) {
    redirect('login');
}
// Member sign-in: 2fa_email is what was entered; 2fa_uid is 0 if no member account has that address (not revealed)
$memberLogin = isset($_SESSION['2fa_email']);
$user = $_SESSION['2fa_uid'] ? find_user((int)$_SESSION['2fa_uid']) : null;
if (!$user && !$memberLogin) {
    clear_pending_login();
    redirect('login');
}
$backToLogin = $memberLogin ? url('login') : url('login', ['mode' => 'password']);

$error = null;

if (is_post()) {
    if (post('action') === 'resend') {
        $wait = CODE_RESEND_WAIT - (time() - (int)($_SESSION['2fa_sent'] ?? 0));
        if ($user && is_locked($user)) {
            clear_pending_login();
            flash('error', login_failed_message());
            header('Location: ' . $backToLogin);
            exit;
        } elseif ((int)($_SESSION['2fa_sends'] ?? 0) >= CODE_MAX_SENDS) {
            clear_pending_login();
            flash('error', t('Too many codes requested. Please sign in again.'));
            header('Location: ' . $backToLogin);
            exit;
        } elseif ($wait > 0) {
            flash('error', t('Please wait {seconds} seconds before requesting a new code.', ['seconds' => $wait]));
        } elseif ($memberLogin && ($tooMany = too_many_codes_message())) {
            flash('error', $tooMany);
        } else {
            if ($memberLogin) {
                throttle_hit('send:' . client_ip_key(), CODE_IP_MAX_SENDS); // resends count like new requests
            }
            // Staff codes need the password first; member codes are limited per account and in total
            if ($user && ($user['role'] !== 'member' || claim_member_code($user))) {
                try {
                    send_login_code($user);
                    flash('success', t('A new code has been sent.'));
                } catch (Throwable $ex) {
                    log_error('Resending login code failed', $ex);
                    flash('error', t('The code could not be sent. Please try again later.'));
                }
            } else {
                // No account behind this address, or one of its limits is reached: behave as if a code was sent
                $_SESSION['2fa_sent'] = time();
                $_SESSION['2fa_sends'] = (int)($_SESSION['2fa_sends'] ?? 0) + 1;
                flash('success', t('A new code has been sent.'));
            }
        }
        redirect('verify');
    }

    $result = verify_login_code(preg_replace('/\D/', '', post('code')), $memberLogin && post('remember') === '1');
    if ($result === true) {
        flash('success', t('Welcome back, {name}!', ['name' => $user['name']]));
        redirect(home_page());
    }
    if (!has_pending_login()) {
        flash('error', $result);
        header('Location: ' . $backToLogin);
        exit;
    }
    $error = $result;
}

auth_header(t('Enter login code'));
?>
<?php if ($memberLogin): ?>
    <p class="muted" id="code-hint"><?= t('If {email} belongs to a library account, we have sent a 6-digit code to it. It is valid for {minutes} minutes.', [
        'email' => '<strong>' . e($_SESSION['2fa_email']) . '</strong>', 'minutes' => intdiv(CODE_TTL, 60)]) ?></p>
<?php else: ?>
    <p class="muted" id="code-hint"><?= t('We sent a 6-digit code to {email}. It is valid for {minutes} minutes.', [
        'email' => '<strong>' . e(mask_email($user['email'])) . '</strong>', 'minutes' => intdiv(CODE_TTL, 60)]) ?></p>
<?php endif; ?>
<?php if (IS_DEV): ?>
    <div class="alert alert-info">DDEV: <code>ddev launch -m</code> → Mailpit</div>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert" id="code-error"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="stack">
    <?= csrf_field() ?>
    <div class="field">
        <label for="code"><?= e(t('Login code')) ?></label>
        <input id="code" name="code" class="code-input" aria-describedby="code-hint<?= $error ? ' code-error' : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?> inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7"
               autocomplete="one-time-code" required autofocus placeholder="000000">
    </div>
    <?php if ($memberLogin): ?>
        <label class="checkbox">
            <input type="checkbox" name="remember" value="1">
            <?= e(t('Stay signed in on this device for {days} days', ['days' => REMEMBER_DAYS])) ?>
        </label>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary btn-block"><?= e(t('Sign in')) ?></button>
</form>
<?php if ($memberLogin): ?>
    <p class="muted small mt"><?= e(t('No code? Check the address and your spam folder. Your e-mail address must be registered with the library – ask the library to invite you.')) ?></p>
<?php endif; ?>
<div class="row-between small mt">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="link-button"><?= e(t('Send new code')) ?></button>
    </form>
    <a href="<?= e($backToLogin) ?>"><?= e(t('Back to sign in')) ?></a>
</div>
<?php auth_footer();
