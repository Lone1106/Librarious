<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Member accounts: members sign in to browse the catalogue, reserve books and see their loans.
 *
 * Administrators invite a member from the member's page. That creates a user with role 'member' linked to the
 * member record (users.member_id) and mails a link to the sign-in page. Member accounts have no password: they sign
 * in with their e-mail address and a code sent to it (see request_member_login_code() in src/auth.php).
 * If a staff account with the member's e-mail address already exists, it is linked instead – staff can borrow too.
 */

/** The account linked to a member, or null. */
function member_account(int $memberId): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE member_id = ?');
    $st->execute([$memberId]);
    return $st->fetch() ?: null;
}

/** Account state for display: none, invited (never signed in yet), active, staff (linked staff account). */
function member_account_state(?array $account): string
{
    if (!$account) {
        return 'none';
    }
    if ($account['role'] !== 'member') {
        return 'staff';
    }
    return $account['last_login_at'] ? 'active' : 'invited';
}

/** Absolute base URL of the app (for links in e-mails): config.php → base_url, or derived from the current request. */
function app_base_url(): string
{
    $base = rtrim((string)config('base_url', ''), '/');
    if ($base !== '') {
        return $base;
    }
    $host = app_host() ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return (is_https() ? 'https' : 'http') . '://' . $host . $dir;
}

/** Absolute address of a page, for links in e-mails. */
function absolute_url(string $page, array $params = []): string
{
    return app_base_url() . '/' . substr(page_url($page, $params), strlen(base_path()));
}

/**
 * Invite a member (again).
 * Returns [true, success message] or [false, error message].
 */
function invite_member(array $member): array
{
    if (!member_can_borrow($member)) {
        return [false, t('Former members cannot get an account.')];
    }
    $email = mb_strtolower(trim((string)$member['email']));
    if (!valid_email($email)) {
        return [false, t('The member needs a valid e-mail address for an account.')];
    }
    $account = member_account((int)$member['id']);
    if ($account && $account['role'] !== 'member') {
        return [false, t('This member is linked to a staff account, which signs in with its own password.')];
    }

    if (!$account) {
        $st = db()->prepare('SELECT * FROM users WHERE email = ?');
        $st->execute([$email]);
        $existing = $st->fetch();
        if ($existing && $existing['member_id']) {
            return [false, t('The e-mail address {email} is already used by another account.', ['email' => $email])];
        }
        if ($existing) {
            // A staff user with the same address: link it, no invitation needed
            db()->prepare('UPDATE users SET member_id = ? WHERE id = ?')->execute([$member['id'], $existing['id']]);
            audit('member.account_linked', 'member', (int)$member['id'], member_name($member), ['account' => $existing['name']]);
            return [true, t('{name} already has a staff account with this e-mail address. It has been linked to the member, so they can borrow books with it.', ['name' => $existing['name']])];
        }
        db()->prepare("INSERT INTO users (name, email, password_hash, role, member_id, created_at) VALUES (?, ?, '', 'member', ?, ?)")
            ->execute([member_name($member), $email, $member['id'], now()]);
        $account = find_user((int)db()->lastInsertId());
    }

    try {
        send_mail($account['email'], t('Your invitation to the library of {club}', ['club' => club_name()]), [
            'title'    => t('Welcome to the library'),
            'greeting' => t('Hello {name},', ['name' => $member['first_name']]),
            'lines'    => [t('you can now use the library of {club} online: browse the catalogue, reserve books and see what you have borrowed.', ['club' => club_name()])],
            'button'   => [t('Sign in'), absolute_url('login')],
            'after'    => [t('You sign in with this e-mail address ({email}). You don\'t need a password: each time, we send you a code by e-mail.', ['email' => $account['email']])],
            'note'     => t('If you did not expect this e-mail, you can ignore it.'),
        ]);
    } catch (Throwable $ex) {
        log_error('Sending member invitation failed', $ex);
        return [false, t('The e-mail could not be sent. Please check the mail configuration (Settings → E-mail).')];
    }
    audit('member.invited', 'member', (int)$member['id'], member_name($member));
    return [true, t('An invitation has been sent to {email}.', ['email' => $account['email']])];
}

/**
 * Remove a member's access: member accounts are deleted, linked staff accounts only unlinked.
 * Open reservations are cancelled (books already lent stay lent).
 */
function revoke_member_access(array $member, ?array $by = null): void
{
    $account = member_account((int)$member['id']);
    if ($account) {
        if ($account['role'] === 'member') {
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$account['id']]);
        } else {
            db()->prepare('UPDATE users SET member_id = NULL WHERE id = ?')->execute([$account['id']]);
        }
        audit('member.access_revoked', 'member', (int)$member['id'], member_name($member), [], $by);
    }
    cancel_member_reservations((int)$member['id'], $by);
}

/**
 * Check before saving a member: may the new e-mail address be used for the linked account?
 * Returns an error message or null.
 */
function member_account_email_problem(int $memberId, string $email): ?string
{
    $account = member_account($memberId);
    if (!$account || $account['role'] !== 'member') {
        return null;
    }
    if ($email === '') {
        return t('This member has an account – the e-mail address is needed to sign in.');
    }
    $st = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id != ?');
    $st->execute([mb_strtolower($email), $account['id']]);
    return $st->fetchColumn() ? t('The e-mail address {email} is already used by another account.', ['email' => $email]) : null;
}

/**
 * After a member was saved (member form or CSV import): former members lose their access (account and open
 * reservations); otherwise name and sign-in address of the member account follow the member record.
 * Check member_account_email_problem() before saving.
 */
function sync_member_account(int $memberId): void
{
    $member = find_member($memberId);
    if (!$member) {
        return;
    }
    if (!member_can_borrow($member)) {
        revoke_member_access($member);
        return;
    }
    $account = member_account($memberId);
    if ($account && $account['role'] === 'member') {
        db()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')
            ->execute([member_name($member), mb_strtolower((string)$member['email']), $account['id']]);
    }
}
