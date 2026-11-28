<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Choose a password via a one-time link (member invitation or new password link, see src/accounts.php).

$token = query('token');
$user = user_for_password_token($token);

if (!$user) {
    auth_header(t('Link expired'));
    ?>
    <p><?= e(t('This link is invalid, expired or has already been used. Please ask the library for a new one.')) ?></p>
    <a class="btn btn-block" href="<?= e(url('login')) ?>"><?= e(t('Back to sign in')) ?></a>
    <?php
    auth_footer();
    return;
}

$errors = [];
if (is_post()) {
    $password = (string)($_POST['password'] ?? '');
    if ($p = password_problem($password, (string)($_POST['password_confirm'] ?? ''))) {
        $errors['password'] = $p;
    } else {
        db()->prepare('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        db()->prepare('DELETE FROM password_tokens WHERE user_id = ?')->execute([$user['id']]);
        throttle_clear('pw:' . $user['id']);
        audit('user.password_set', $user['member_id'] ? 'member' : 'user', (int)($user['member_id'] ?: $user['id']), $user['name'], [], $user);
        logout(); // a session of someone else in this browser must not continue
        flash('success', t('Your password has been saved. You can sign in now.'));
        redirect('login');
    }
}

auth_header($user['password_hash'] === '' ? t('Choose your password') : t('Set a new password'));
?>
<p class="muted"><?= e(t('You sign in with {email}. A code will be sent to this address each time you sign in.', ['email' => $user['email']])) ?></p>
<form method="post" class="stack" action="<?= e(url('set_password', ['token' => $token])) ?>">
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($user['email']) ?>" autocomplete="username" hidden>
    <?php form_field('password', ['label' => t('Password'), 'type' => 'password', 'required' => true, 'span' => 12,
        'help' => t('At least {min} characters.', ['min' => MIN_PASSWORD_LENGTH])], '', $errors['password'] ?? null); ?>
    <?php form_field('password_confirm', ['label' => t('Repeat password'), 'type' => 'password', 'required' => true, 'span' => 12], ''); ?>
    <button type="submit" class="btn btn-primary btn-block"><?= e(t('Save password')) ?></button>
</form>
<?php auth_footer();
