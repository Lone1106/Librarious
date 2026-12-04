<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Add a staff user (administrator or read-only). Requires the current password, so a hijacked session alone can't
// create a backdoor account. Administrators only (see page_allowed()). Members get their accounts on their page.

$errors = [];
$v = ['name' => '', 'email' => '', 'role' => 'admin'];
$reauthOk = fn() => verify_current_password((string)($_POST['current_password'] ?? ''));

if (is_post()) {
    $action = post('action');
    if ($action === 'create') {
        $v = ['name' => post('name'), 'email' => mb_strtolower(post('email')), 'role' => post('role')];
        $password = (string)($_POST['password'] ?? '');
        if ($v['name'] === '' || mb_strlen($v['name']) > 120) $errors['name'] = t('Please enter a name.');
        if (!valid_email($v['email'])) {
            $errors['email'] = t('Please enter a valid e-mail address.');
        } else {
            $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
            $st->execute([$v['email']]);
            if ($st->fetchColumn()) $errors['email'] = t('A user with this e-mail already exists.');
        }
        if (!isset(ROLES[$v['role']])) $errors['role'] = t('Invalid selection.');
        if ($p = password_problem($password, (string)($_POST['password_confirm'] ?? ''))) $errors['password'] = $p;
        if (!$reauthOk()) $errors['current_password'] = t('Your current password is incorrect.');

        if (!$errors) {
            db()->prepare('INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$v['name'], $v['email'], password_hash($password, PASSWORD_DEFAULT), $v['role'], now()]);
            audit('user.created', 'user', (int)db()->lastInsertId(), $v['name'], ['role' => $v['role']]);
            flash('success', t('User "{name}" created.', ['name' => $v['name']]));
            redirect('users');
        }
    }
}

$roleOptions = array_map('t', ROLES);

layout_header(t('Add user'), 'users');
?>
<form method="post" class="card card-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">

    <?php form_section_start(t('Account'), t('The new user receives login codes at this address.'), 3); ?>
        <?php form_field('name', ['label' => t('Name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null); ?>
        <?php form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null); ?>
        <?php form_field('role', ['label' => t('Role'), 'type' => 'select', 'options' => $roleOptions, 'required' => true,
            'help' => t('Read-only users can view books, loans and members but not change anything, export or see settings.')], $v['role'], $errors['role'] ?? null); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Login data'), t('At least {min} characters.', ['min' => MIN_PASSWORD_LENGTH]), 3); ?>
        <?php form_field('password', ['label' => t('Initial password'), 'type' => 'password', 'required' => true], '', $errors['password'] ?? null); ?>
        <?php form_field('password_confirm', ['label' => t('Repeat password'), 'type' => 'password', 'required' => true], ''); ?>
    <?php form_section_end(); ?>

    <?php form_section_start(t('Confirmation'), '', 3); ?>
        <?php form_field('current_password', ['label' => t('Your current password'), 'type' => 'password', 'required' => true], '', $errors['current_password'] ?? null); ?>
    <?php form_section_end(); ?>

    <div class="form-actions bar">
        <button type="submit" class="btn btn-primary"><?= e(t('Add user')) ?></button>
        <a href="<?= e(url('users')) ?>" class="btn btn-ghost"><?= e(t('Cancel')) ?></a>
    </div>
</form>
<?php layout_footer();
