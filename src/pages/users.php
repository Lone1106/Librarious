<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// User management: administrators and read-only users (adding: user_new.php). Deleting and changing roles require
// the current password, so a hijacked session alone can't promote a backdoor account or remove the real administrators.

$me = current_user();
$reauthOk = fn() => verify_current_password((string)($_POST['current_password'] ?? ''));

if (is_post()) {
    $action = post('action');
    $target = in_array($action, ['delete', 'role'], true) ? find_user((int)post('id')) : null;
    if ($target && $target['role'] === 'member') {
        $target = null; // member accounts are managed on the member's page
    }

    if ($target && (int)$target['id'] === (int)$me['id']) {
        flash('error', t('You cannot change or delete your own account here.'));
        redirect('users');
    }

    if ($action === 'delete' && $target) {
        if (!$reauthOk()) {
            flash('error', t('Your current password is incorrect.'));
            redirect('users');
        }
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$target['id']]);
        audit('user.deleted', 'user', (int)$target['id'], $target['name']);
        // Linked to a member? Without the account, nobody can pick up or cancel its reservations online
        if ($target['member_id']) {
            cancel_member_reservations((int)$target['member_id']);
        }
        flash('success', t('User "{name}" deleted.', ['name' => $target['name']]));
        redirect('users');
    }

    if ($action === 'role' && $target) {
        $role = post('role');
        if (!isset(ROLES[$role])) {
            flash('error', t('Invalid selection.'));
        } elseif (!$reauthOk()) {
            flash('error', t('Your current password is incorrect.'));
        } elseif ($role !== $target['role']) {
            db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $target['id']]);
            audit('user.role_changed', 'user', (int)$target['id'], $target['name'], ['role' => [$target['role'], $role]]);
            flash('success', t('{name} is now: {role}.', ['name' => $target['name'], 'role' => role_label($role)]));
        }
        redirect('users');
    }
}

$users = db()->query("SELECT id, name, email, role, last_login_at FROM users WHERE role != 'member' ORDER BY name COLLATE ALPHA")->fetchAll();
$roleOptions = array_map('t', ROLES);

layout_header(t('Users'), 'users');
?>
<div class="toolbar">
    <div class="actions push-right">
        <a class="btn btn-primary" href="<?= e(url('user_new')) ?>"><span aria-hidden="true">+</span> <?= e(t('Add user')) ?></a>
    </div>
</div>
<div class="card card-flush">
    <div class="table-scroll" role="region" aria-labelledby="users-caption" tabindex="0">
    <table class="table">
        <caption id="users-caption" class="visually-hidden"><?= e(t('Users')) ?></caption>
        <thead><tr>
            <th scope="col"><?= e(t('Name')) ?></th>
            <th scope="col"><?= e(t('E-mail')) ?></th>
            <th scope="col"><?= e(t('Role')) ?></th>
            <th scope="col"><?= e(t('Last login')) ?></th>
            <th scope="col"><span class="visually-hidden"><?= e(t('Actions')) ?></span></th>
        </tr></thead>
        <tbody>
        <?php foreach ($users as $u): $self = (int)$u['id'] === (int)$me['id']; ?>
            <tr>
                <td><?= e($u['name']) ?><?= $self ? ' <span class="badge">' . e(t('you')) . '</span>' : '' ?></td>
                <td><?= e($u['email']) ?></td>
                <td><span class="badge<?= $u['role'] === 'admin' ? ' badge-passive' : '' ?>"><?= e(role_label($u['role'])) ?></span></td>
                <td class="muted"><?= e(format_datetime($u['last_login_at'])) ?></td>
                <td class="right">
                    <?php if (!$self): ?>
                        <details class="role-details">
                            <summary><span class="role-change"><?= e(t('Manage')) ?><span class="visually-hidden">: <?= e($u['name']) ?></span></span></summary>
                            <?php /* One form for both actions – they share the password field. Enter = the first button (Save). */ ?>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <label for="role-<?= (int)$u['id'] ?>"><?= e(t('Role')) ?></label>
                                <select id="role-<?= (int)$u['id'] ?>" name="role">
                                    <?php foreach ($roleOptions as $key => $label): ?>
                                        <option value="<?= e($key) ?>"<?= $u['role'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label for="pw-<?= (int)$u['id'] ?>"><?= e(t('Your current password')) ?></label>
                                <input id="pw-<?= (int)$u['id'] ?>" type="password" name="current_password" required autocomplete="current-password">
                                <div class="inline-actions">
                                    <button type="submit" name="action" value="role" class="btn btn-primary btn-sm"><?= e(t('Save role')) ?></button>
                                    <button type="submit" name="action" value="delete" class="btn btn-danger btn-sm"
                                            data-confirm="<?= e(t('Really delete user {name}?', ['name' => $u['name']])) ?>"><?= e(t('Delete user')) ?></button>
                                </div>
                            </form>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php layout_footer();
