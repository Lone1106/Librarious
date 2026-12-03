<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Sign in. Members (default): e-mail address only, then a code by e-mail. Staff (?mode=password): password + code.

if (current_user()) {
    redirect(home_page());
}

$staff = query('mode') === 'password';
$error = null;
$email = '';

if (is_post()) {
    $email = mb_strtolower(post('email'));

    if ($staff) {
        $result = attempt_login($email, (string)($_POST['password'] ?? ''));
        if (is_array($result)) {
            clear_pending_login();
            try {
                send_login_code($result);
                redirect('verify');
            } catch (Throwable $ex) {
                log_error('Sending login code failed', $ex);
                $error = t('The login code could not be sent by e-mail. Please check the mail configuration or contact your administrator.');
            }
        } else {
            $error = $result;
        }
    } elseif (!valid_email($email)) {
        $error = t('Please enter a valid e-mail address.');
    } else {
        try {
            $error = request_member_login_code($email);
            if ($error === null) {
                redirect('verify');
            }
        } catch (Throwable $ex) {
            clear_pending_login();
            log_error('Sending member login code failed', $ex);
            $error = t('The login code could not be sent by e-mail. Please try again later or contact the library.');
        }
    }
}

auth_header(t('Sign in'));
?>
<?php if (!$staff): ?>
    <p class="muted"><?= e(t('Enter your e-mail address. We will send you a code to sign in – no password needed.')) ?></p>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="stack" action="<?= e($staff ? url('login', ['mode' => 'password']) : url('login')) ?>">
    <?= csrf_field() ?>
    <div class="field">
        <label for="email"><?= e(t('E-mail')) ?></label>
        <input id="email" type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="<?= $staff ? 'username' : 'email' ?>">
    </div>
    <?php if ($staff): ?>
        <div class="field">
            <label for="password"><?= e(t('Password')) ?></label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
        </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary btn-block"><?= e($staff ? t('Continue') : t('Send login code')) ?></button>
</form>
<p class="small mt">
    <?php if ($staff): ?>
        <a href="<?= e(url('login')) ?>"><?= e(t('Members: sign in with an e-mail code')) ?></a>
    <?php else: ?>
        <a href="<?= e(url('login', ['mode' => 'password'])) ?>"><?= e(t('Staff: sign in with password')) ?></a>
    <?php endif; ?>
</p>
<?php auth_footer();
