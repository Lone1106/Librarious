<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Models\AuditModel;
use App\Models\LoanModel;
use App\Models\UserModel;

/**
 * Staff users: administrators and read-only users. Adding, deleting and changing roles require the current password,
 * so a hijacked session alone can't create a backdoor account, promote one or remove the real administrators.
 * Administrators only. Members get their accounts on their page (MemberAccounts).
 * Also here: which administrators get an e-mail for every new reservation (LoanModel::notifyAdmins()).
 */
class Users extends BaseController
{
    public function index()
    {
        $users = model(UserModel::class);
        $me    = $this->auth->user();

        // Who gets an e-mail for every new reservation: the checked administrators
        if ($this->isPost() && post('action') === 'notify') {
            $ids = array_values(array_filter(array_map('intval', (array) ($this->request->getPost('notify') ?? []))));
            [$before, $after] = $users->setReservationRecipients($ids);
            if ($before !== $after) {
                audit('user.notify_changed', null, null, null, ['notify_reservations' => [implode(', ', $before), implode(', ', $after)]]);
            }
            flash('success', t('Reservation e-mails saved.'));

            return $this->redirectTo('users');
        }

        return view('pages/users', [
            'title'  => t('Users'),
            'active' => 'users',
            'me'     => $me,
            'users'  => $users->staff(),
        ]);
    }

    /**
     * Edit another staff user: name, e-mail, role – or delete them. Your own account is changed under "My account",
     * member accounts on the member's page.
     */
    public function edit(?string $id = null)
    {
        $users  = model(UserModel::class);
        $me     = $this->auth->user();
        $target = $id !== null ? $users->findUser((int) $id) : null;
        if (! $target || $target['role'] === 'member') {
            flash('error', t('User not found.'));

            return $this->redirectTo('users');
        }
        if ((int) $target['id'] === (int) $me['id']) {
            return $this->redirectTo('account');
        }

        $v      = ['name' => $target['name'], 'email' => $target['email'], 'role' => $target['role']];
        $errors = [];

        if ($this->isPost()) {
            $passwordOk = $this->auth->verifyCurrentPassword(post_raw('current_password'));

            if (post('action') === 'delete') {
                if (! $passwordOk) {
                    $errors['current_password'] = t('Your current password is incorrect.');
                } else {
                    $users->remove((int) $target['id']);
                    audit('user.deleted', 'user', (int) $target['id'], $target['name']);
                    // Linked to a member? Without the account, nobody can pick up or cancel its reservations online
                    if ($target['member_id']) {
                        model(LoanModel::class)->cancelMemberReservations((int) $target['member_id']);
                    }
                    flash('success', t('User "{name}" deleted.', ['name' => $target['name']]));

                    return $this->redirectTo('users');
                }
            } else {
                $v      = ['name' => post('name'), 'email' => mb_strtolower(post('email')), 'role' => post('role')];
                $errors = $this->validationErrors($v + ['id' => (string) $target['id']], [
                    'name'  => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'], t('Please enter a name.'))],
                    'email' => ['rules' => 'valid_email|is_unique[users.email,id,{id}]', 'errors' => [
                        'valid_email' => t('Please enter a valid e-mail address.'),
                        'is_unique'   => t('A user with this e-mail already exists.'),
                    ]],
                    'role'  => ['rules' => 'in_list[' . implode(',', array_keys(Auth::ROLES)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
                    'id'    => 'is_natural', // CodeIgniter validates placeholder values too
                ]);
                if (! $passwordOk) {
                    $errors['current_password'] = t('Your current password is incorrect.');
                }

                if (! $errors) {
                    $fields = $v;
                    if ($v['role'] !== 'admin') {
                        $fields['notify_reservations'] = 0; // reservation e-mails are for administrators only
                    }
                    $users->setFields((int) $target['id'], $fields);
                    if ($diff = AuditModel::diff($target, $v, ['name', 'email'])) {
                        audit('user.updated', 'user', (int) $target['id'], $v['name'], $diff);
                    }
                    if ($v['role'] !== $target['role']) {
                        audit('user.role_changed', 'user', (int) $target['id'], $v['name'], ['role' => [$target['role'], $v['role']]]);
                    }
                    flash('success', t('User "{name}" saved.', ['name' => $v['name']]));

                    return $this->redirectTo('users');
                }
            }
        }

        return view('pages/user_edit', [
            'title'       => t('Edit: {name}', ['name' => $target['name']]),
            'active'      => 'users',
            'target'      => $target,
            'v'           => $v,
            'errors'      => $errors,
            'roleOptions' => array_map('t', Auth::ROLES),
        ]);
    }

    /** Add a staff user (administrator or read-only). */
    public function create()
    {
        $users  = model(UserModel::class);
        $errors = [];
        $v      = ['name' => '', 'email' => '', 'role' => 'admin'];

        if ($this->isPost() && post('action') === 'create') {
            $v        = ['name' => post('name'), 'email' => mb_strtolower(post('email')), 'role' => post('role')];
            $password = post_raw('password');
            $errors   = $this->validationErrors($v + ['password' => $password, 'password_confirm' => post_raw('password_confirm')], [
                'name'     => ['rules' => 'required|max_length[120]', 'errors' => array_fill_keys(['required', 'max_length'], t('Please enter a name.'))],
                'email'    => ['rules' => 'valid_email|is_unique[users.email]', 'errors' => [
                    'valid_email' => t('Please enter a valid e-mail address.'),
                    'is_unique'   => t('A user with this e-mail already exists.'),
                ]],
                'role'     => ['rules' => 'in_list[' . implode(',', array_keys(Auth::ROLES)) . ']', 'errors' => ['in_list' => t('Invalid selection.')]],
                'password' => self::passwordRules('password_confirm'),
            ]);
            if (! $this->auth->verifyCurrentPassword(post_raw('current_password'))) {
                $errors['current_password'] = t('Your current password is incorrect.');
            }

            if (! $errors) {
                $id = $users->createUser($v['name'], $v['email'], password_hash($password, PASSWORD_DEFAULT), $v['role']);
                audit('user.created', 'user', $id, $v['name'], ['role' => $v['role']]);
                flash('success', t('User "{name}" created.', ['name' => $v['name']]));

                return $this->redirectTo('users');
            }
        }

        return view('pages/user_new', [
            'title'       => t('Add user'),
            'active'      => 'users',
            'errors'      => $errors,
            'v'           => $v,
            'roleOptions' => array_map('t', Auth::ROLES),
        ]);
    }
}
