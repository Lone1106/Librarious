<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Member accounts: members sign in to browse the catalogue, reserve books and see their loans.
 *
 * Administrators invite a member from the member's page. That creates a user with role 'member' linked to the
 * member record (users.member_id) and no password yet, and mails a one-time link to set one (valid INVITE_TTL).
 * The same link type resets a forgotten password ("Send new password link").
 * If a staff account with the member's e-mail address already exists, it is linked instead – staff can borrow too.
 * Sign-in works exactly like for staff (password + e-mail code).
 */

const INVITE_TTL = 7 * 86400;

/** The account linked to a member, or null. */
function member_account(int $memberId): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE member_id = ?');
    $st->execute([$memberId]);
    return $st->fetch() ?: null;
}

/** Account state for display: none, invited (no password yet), expired (invitation expired), active, staff (linked staff account). */
function member_account_state(?array $account): string
{
    if (!$account) {
        return 'none';
    }
    if ($account['role'] !== 'member') {
        return 'staff';
    }
    if ($account['password_hash'] === '') {
        $st = db()->prepare('SELECT MAX(expires_at) FROM password_tokens WHERE user_id = ?');
        $st->execute([$account['id']]);
        return (int)$st->fetchColumn() > time() ? 'invited' : 'expired';
    }
    return 'active';
}

/** Absolute base URL of the app (for links in e-mails): config.php → base_url, or derived from the current request. */
function app_base_url(): string
{
    $base = rtrim((string)config('base_url', ''), '/');
    if ($base !== '') {
        return $base;
    }
    $host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
        $host = 'localhost';
    }
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return (is_https() ? 'https' : 'http') . '://' . $host . $dir;
}

/** Create a new one-time password link for a user (older links stop working). Returns the token. */
function create_password_token(int $userId): string
{
    $token = bin2hex(random_bytes(32));
    db()->prepare('DELETE FROM password_tokens WHERE user_id = ?')->execute([$userId]);
    db()->prepare('INSERT INTO password_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')
        ->execute([$userId, hash('sha256', $token), time() + INVITE_TTL]);
    return $token;
}

/** The user a valid, unexpired token belongs to – or null. */
function user_for_password_token(string $token): ?array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        return null;
    }
    $st = db()->prepare('SELECT u.* FROM password_tokens p JOIN users u ON u.id = p.user_id WHERE p.token_hash = ? AND p.expires_at > ?');
    $st->execute([hash('sha256', $token), time()]);
    return $st->fetch() ?: null;
}

/**
 * Invite a member, or send a new password link to an existing member account.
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

    $isReset = $account['password_hash'] !== '';
    $link = app_base_url() . '/' . url('set_password', ['token' => create_password_token((int)$account['id'])]);
    $days = intdiv(INVITE_TTL, 86400);
    try {
        send_mail($account['email'], $isReset
            ? t('Set a new password for {club}', ['club' => club_name()])
            : t('Your invitation to the library of {club}', ['club' => club_name()]), [
            'title'    => $isReset ? t('Set a new password') : t('Welcome to the library'),
            'greeting' => t('Hello {name},', ['name' => $member['first_name']]),
            'lines'    => [$isReset
                ? t('a new password was requested for your library account at {club}. Use the button below to set it.', ['club' => club_name()])
                : t('you can now use the library of {club} online: browse the catalogue, reserve books and see what you have borrowed. Use the button below to choose your password.', ['club' => club_name()])],
            'button'   => [$isReset ? t('Set new password') : t('Choose password'), $link],
            'after'    => [t('The link is valid for {days} days and can only be used once. You sign in with this e-mail address.', ['days' => $days])],
            'note'     => t('If you did not expect this e-mail, you can ignore it.'),
        ]);
    } catch (Throwable $ex) {
        log_error('Sending member invitation failed', $ex);
        return [false, t('The e-mail could not be sent. Please check the mail configuration (Settings → E-mail).')];
    }
    audit($isReset ? 'member.password_link' : 'member.invited', 'member', (int)$member['id'], member_name($member));
    return [true, $isReset
        ? t('A link to set a new password has been sent to {email}.', ['email' => $account['email']])
        : t('An invitation has been sent to {email}.', ['email' => $account['email']])];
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

/** After a member was saved: keep name and sign-in address of the member account in sync. */
function sync_member_account(int $memberId): void
{
    $account = member_account($memberId);
    $member = find_member($memberId);
    if ($account && $member && $account['role'] === 'member') {
        db()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')
            ->execute([member_name($member), mb_strtolower((string)$member['email']), $account['id']]);
    }
}
