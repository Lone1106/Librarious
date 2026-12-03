<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

const MAX_LOGIN_FAILS     = 5;     // wrong login codes + wrong passwords in re-checks per account within 24 h → locked for 24 h
const IP_MAX_FAILS        = 10;    // failed sign-in attempts from one IP address before it is blocked
const ACCOUNT_MAX_PW_FAILS = 50;   // wrong passwords for one account (from all IP addresses) before it is locked
const LOCK_SECONDS        = 900;   // block duration for IP addresses and code requests (15 min)
const CODE_TTL            = 600;   // 2FA code lifetime (10 min)
const CODE_MAX_ATTEMPTS   = 5;     // wrong codes before the code is invalidated
const CODE_RESEND_WAIT    = 60;    // seconds between code e-mails
const CODE_MAX_SENDS      = 5;     // codes per login attempt
const SESSION_IDLE        = 3600;  // auto logout after 60 min of inactivity
const MIN_PASSWORD_LENGTH = 10;
const CODE_IP_MAX_SENDS   = 20;    // member login codes requested from one IP address before it is blocked
const CODE_DAILY_MAX_SENDS = 10;   // member login codes per account within 24 hours
const CODE_HOURLY_BUDGET  = 50;    // member login codes per hour for all accounts together – protects the host's mail quota
const THROTTLE_DAY        = 86400; // window of the daily limits (the longest throttling window)
const REMEMBER_DAYS       = 30;    // members who chose "stay signed in" stay signed in this long after their last visit
const REMEMBER_COOKIE     = 'librarious_remember';

/**
 * Roles: staff roles are 'admin' (everything) and 'viewer' (read-only: dashboard, books, loans, members).
 * 'member' accounts belong to a member (users.member_id, see src/accounts.php): they see the catalogue, can reserve
 * books and see their own loans. Staff accounts can be linked to a member as well and then borrow like members.
 *
 * Sign-in: staff use password + e-mail code. Member accounts have no password – they sign in with an e-mail code only
 * (request_member_login_code()) and may stay signed in on a device for REMEMBER_DAYS ("stay signed in" cookie).
 * Enforced centrally in index.php via page_allowed().
 */
const ROLES = ['admin' => 'Administrator', 'viewer' => 'Read-only'];

/** Pages read-only staff may open. */
const VIEWER_PAGES = ['dashboard', 'books', 'book', 'loans', 'members', 'member_view', 'account', 'logout'];

/** Pages member accounts may open. */
const MEMBER_PAGES = ['books', 'book', 'my_loans', 'account', 'logout'];

/** Pages where anyone linked to a member may send forms (reserve, cancel) – these pages check every action themselves. */
const BORROWER_PAGES = ['book', 'my_loans'];

function role_label(string $role): string
{
    return t((ROLES + ['member' => 'Member'])[$role] ?? $role);
}

/** May the signed-in user open $page (and send a form to it)? */
function page_allowed(string $page, bool $post): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    if (is_admin($user)) {
        return true;
    }
    if (in_array($page, BORROWER_PAGES, true) && current_member()) {
        return true;
    }
    $pages = $user['role'] === 'viewer' ? VIEWER_PAGES : MEMBER_PAGES;
    return in_array($page, $pages, true) && (!$post || in_array($page, ['account', 'logout'], true));
}

/** Start page after sign-in: the catalogue for members, the dashboard for staff. */
function home_page(): string
{
    return (current_user()['role'] ?? '') === 'member' ? 'books' : 'dashboard';
}

/** Is the signed-in user staff (admin or read-only), not a member account? */
function is_staff(): bool
{
    return isset(ROLES[current_user()['role'] ?? '']);
}

/** The member record linked to the signed-in user (if any and still active in the library). */
function current_member(): ?array
{
    $user = current_user();
    if (!$user || !$user['member_id']) {
        return null;
    }
    $member = find_member((int)$user['member_id']);
    return $member && !$member['anonymised_at'] ? $member : null;
}

/** Is the (signed-in) user a full administrator? */
function is_admin(?array $user = null): bool
{
    $user ??= current_user();
    return ($user['role'] ?? '') === 'admin';
}

function user_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

function find_user(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function current_user(bool $reload = false): ?array
{
    static $cache = null;
    if (empty($_SESSION['uid'])) {
        return $cache = restore_remembered_login();
    }
    if ($cache !== null && !$reload && (int)$cache['id'] === (int)$_SESSION['uid']) {
        return $cache;
    }
    if (time() - (int)($_SESSION['last_seen'] ?? 0) > SESSION_IDLE) {
        // The session ends, but a member who chose "stay signed in" is signed in again right away
        $_SESSION = [];
        session_regenerate_id(true);
        if ($cache = restore_remembered_login()) {
            return $cache;
        }
        flash('info', t('You have been signed out due to inactivity.'));
        return null;
    }
    $user = find_user((int)$_SESSION['uid']);
    // Deleted user, password changed elsewhere, or member account whose member is gone → end this session
    if (!$user || !hash_equals(password_fingerprint($user), (string)($_SESSION['pwfp'] ?? ''))
        || ($user['role'] === 'member' && !$user['member_id'])) {
        logout();
        return null;
    }
    $_SESSION['last_seen'] = time();
    return $cache = $user;
}

/** Short fingerprint of the password hash – sessions die when the password changes. */
function password_fingerprint(array $user): string
{
    return hash('sha256', 'librarious-session|' . $user['id'] . '|' . $user['password_hash']);
}

/** Start the signed-in session for $user (after the e-mail code, or from a "stay signed in" cookie). */
function start_user_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['pwfp'] = password_fingerprint($user);
    $_SESSION['last_seen'] = time();
    unset($_SESSION['csrf']);
}

// ---------------------------------------------------------------- "stay signed in" (member accounts only)
//
// A random token in a cookie, stored hashed in remember_tokens. Each use replaces it with a new one (valid for
// REMEMBER_DAYS), so a copied cookie stops working once the member's own browser has used it again. It ends with
// signing out, when the account is removed (ON DELETE CASCADE) or when it is no longer a member account.

const REMEMBER_GRACE = 60; // a replaced token still works this long – for requests the browser sent at the same time

function set_remember_cookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function remember_login(array $user): void
{
    $token = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_DAYS * 86400;
    db()->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')
        ->execute([$user['id'], hash('sha256', $token), $expires]);
    set_remember_cookie($token, $expires);
}

/** Sign in from a valid "stay signed in" cookie. Returns the user, or null (an invalid cookie is removed). */
function restore_remembered_login(): ?array
{
    $token = (string)($_COOKIE[REMEMBER_COOKIE] ?? '');
    if ($token === '') {
        return null;
    }
    $user = null;
    if (preg_match('/^[0-9a-f]{64}$/', $token)) {
        $st = db()->prepare("SELECT u.*, r.id AS remember_id, r.expires_at AS remember_expires FROM remember_tokens r JOIN users u ON u.id = r.user_id
                             WHERE r.token_hash = ? AND r.expires_at > ? AND u.role = 'member' AND u.member_id IS NOT NULL");
        $st->execute([hash('sha256', $token), time()]);
        $user = $st->fetch() ?: null;
    }
    if (!$user) {
        unset($_COOKIE[REMEMBER_COOKIE]);
        set_remember_cookie('', 1);
        return null;
    }
    // Replace the token – unless another request has just done that (then its response sets the new cookie)
    if ((int)$user['remember_expires'] > time() + REMEMBER_GRACE) {
        db()->prepare('UPDATE remember_tokens SET expires_at = ? WHERE id = ?')->execute([time() + REMEMBER_GRACE, $user['remember_id']]);
        remember_login($user);
    }
    unset($user['remember_id'], $user['remember_expires']);
    start_user_session($user);
    db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([now(), $user['id']]);
    return $user;
}

/** Remove this browser's "stay signed in" token (signing out). */
function forget_login(): void
{
    $token = (string)($_COOKIE[REMEMBER_COOKIE] ?? '');
    if ($token !== '') {
        db()->prepare('DELETE FROM remember_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        unset($_COOKIE[REMEMBER_COOKIE]);
        set_remember_cookie('', 1);
    }
}

function password_problem(string $password, string $confirm): ?string
{
    if (mb_strlen($password) < MIN_PASSWORD_LENGTH) {
        return t('The password must be at least {min} characters long.', ['min' => MIN_PASSWORD_LENGTH]);
    }
    if ($password !== $confirm) {
        return t('The passwords do not match.');
    }
    return null;
}

/** One generic message for every failure so attackers can't tell whether an account exists or is locked. */
function login_failed_message(): string
{
    return t('Sign-in failed. Please check your e-mail address and password. After repeated failed attempts, sign-in is blocked temporarily – for up to a day.');
}

/**
 * Account locked – by MAX_LOGIN_FAILS wrong codes / password re-checks within a day, or by many wrong passwords from
 * different IP addresses? (users.locked_until is no longer set by the app; it is still honoured for older locks.)
 */
function is_locked(array $user): bool
{
    return ($user['locked_until'] && (int)$user['locked_until'] > time())
        || (isset($user['id']) && (throttle_locked('pw:' . $user['id']) || throttle_locked('fail:' . $user['id'])));
}

/**
 * Count a wrong login code or a wrong password in a re-check. After MAX_LOGIN_FAILS within 24 hours the account is
 * locked for 24 hours – a 6-digit code then allows a handful of guesses a day. A successful sign-in resets the count.
 */
function register_login_failure(int $userId): void
{
    throttle_hit('fail:' . $userId, MAX_LOGIN_FAILS, THROTTLE_DAY);
}

// ---------------------------------------------------------------- throttling
//
// Wrong passwords block the IP address they come from, not the account – otherwise anyone who knows an
// administrator's e-mail address could keep them locked out. Only many wrong passwords from different
// addresses (ACCOUNT_MAX_PW_FAILS) lock the account itself. Wrong login codes count against the account itself
// (MAX_LOGIN_FAILS within a day lock it for a day – otherwise a 6-digit code could be guessed slowly): for staff,
// entering a code requires the password. Member accounts have no password, so anyone who knows a member's address can
// trigger that lock – members who chose "stay signed in" are not affected.
// Member codes are e-mailed to anyone who knows a member's address, so sending them is limited per IP address
// (CODE_IP_MAX_SENDS, resends included), per account (CODE_MAX_SENDS, CODE_DAILY_MAX_SENDS) and for all accounts
// together (CODE_HOURLY_BUDGET): the form can't be used to flood mailboxes or to use up the host's mail quota, which
// staff need for their own login codes (those don't count towards the budget – they require the password).
// Behind a proxy/CDN all visitors would share the proxy's address – see 'client_ip_header' in config.php.

/** Throttling key of the hourly budget for member login codes. */
const CODE_BUDGET_KEY = 'send:all';

/** The visitor's IP address: REMOTE_ADDR, or the header named in config.php → client_ip_header (proxy/CDN). */
function client_ip(): string
{
    $header = (string)config('client_ip_header', '');
    if ($header !== '') {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', preg_replace('/^HTTP_/i', '', $header)));
        // With several addresses (X-Forwarded-For: client, proxy …) the last one is the one the proxy added itself –
        // the ones before it come from the client and could be forged
        $list = array_map('trim', explode(',', (string)($_SERVER[$key] ?? '')));
        $ip = (string)end($list);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/** Throttling key of the client address; IPv6 addresses are grouped by /64 (one connection usually owns a whole /64). */
function client_ip_key(): string
{
    $ip = client_ip();
    $bin = @inet_pton($ip);
    return 'ip:' . ($bin !== false && strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) . '/64' : $ip);
}

function throttle_locked(string $key): bool
{
    $st = db()->prepare('SELECT locked_until FROM login_throttle WHERE key = ?');
    $st->execute([$key]);
    return (int)$st->fetchColumn() > time();
}

/**
 * Count a failure (or a sent code) for $key; it is blocked for $window seconds when $max of them happen within
 * $window. Returns true if this hit blocked it.
 */
function throttle_hit(string $key, int $max, int $window = LOCK_SECONDS): bool
{
    $now = time();
    $db = db();
    $db->prepare('INSERT OR IGNORE INTO login_throttle (key, fails, window_start) VALUES (?, 0, ?)')->execute([$key, $now]);
    $db->prepare('UPDATE login_throttle SET fails = 0, window_start = ? WHERE key = ? AND window_start < ?')
        ->execute([$now, $key, $now - $window]);
    $db->prepare('UPDATE login_throttle SET fails = fails + 1 WHERE key = ?')->execute([$key]);
    $st = $db->prepare('UPDATE login_throttle SET fails = 0, window_start = ?, locked_until = ? WHERE key = ? AND fails >= ?');
    $st->execute([$now, $now + $window, $key, $max]);
    return $st->rowCount() > 0;
}

function throttle_clear(string $key): void
{
    db()->prepare('DELETE FROM login_throttle WHERE key = ?')->execute([$key]);
}

/**
 * Step 1: check e-mail + password. Returns the user row on success, an error message otherwise.
 * The failure counters are NOT reset here – only after the e-mail code was entered correctly.
 */
function attempt_login(string $email, string $password): array|string
{
    $ip = client_ip_key();
    if (throttle_locked($ip)) {
        return login_failed_message(); // blocked address: the password isn't even checked
    }
    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user) {
        password_hash($password, PASSWORD_DEFAULT); // costs about the same as a verify → no timing hint
        throttle_hit($ip, IP_MAX_FAILS);
        return login_failed_message();
    }
    $valid = password_verify($password, $user['password_hash']); // always verify → equal timing for locked accounts
    if (is_locked($user) || !$valid) {
        throttle_hit($ip, IP_MAX_FAILS);
        if (!$valid) {
            throttle_hit('pw:' . $user['id'], ACCOUNT_MAX_PW_FAILS);
        }
        return login_failed_message();
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    return $user;
}

/** Random 6-digit code (login codes, e-mail confirmation). */
function random_code(): string
{
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Generic message when too many member login codes were requested (from this IP address, or by everyone together) –
 * doesn't tell whether the address has an account. Null if codes may be requested.
 */
function too_many_codes_message(): ?string
{
    return match (true) {
        throttle_locked(CODE_BUDGET_KEY) => t('Too many login codes were requested. Please try again in {minutes} minutes.', ['minutes' => 60]),
        throttle_locked(client_ip_key()), throttle_locked('send:' . client_ip_key())
            => t('Too many login codes were requested. Please try again in {minutes} minutes.', ['minutes' => intdiv(LOCK_SECONDS, 60)]),
        default => null,
    };
}

/**
 * May the member account $user get a login code now? Counts the code if so. False if the account is locked or one of
 * its limits (CODE_MAX_SENDS, CODE_DAILY_MAX_SENDS) or the hourly budget for all accounts is reached – callers then
 * behave as if a code was sent, so the answer doesn't reveal the account or its state.
 */
function claim_member_code(array $user): bool
{
    $id = (int)$user['id'];
    if (is_locked($user) || throttle_locked('send:' . $id) || throttle_locked('sendday:' . $id) || throttle_locked(CODE_BUDGET_KEY)) {
        return false;
    }
    throttle_hit('send:' . $id, CODE_MAX_SENDS);
    throttle_hit('sendday:' . $id, CODE_DAILY_MAX_SENDS, THROTTLE_DAY);
    if (throttle_hit(CODE_BUDGET_KEY, CODE_HOURLY_BUDGET, 3600)) {
        log_error('More than ' . CODE_HOURLY_BUDGET . ' member login codes were requested within an hour – possibly an attack on '
            . 'the sign-in form. Member login codes are paused for an hour; staff can still sign in.');
    }
    return true;
}

/**
 * Members, step 1: e-mail a login code to the member account with this address. Returns null or an error message;
 * throws if the mail could not be sent.
 * Addresses without a member account get the same answer (and a pending login that no code matches), so the form
 * doesn't reveal who has an account. Staff accounts never get a code here – they sign in with their password.
 */
function request_member_login_code(string $email): ?string
{
    if ($tooMany = too_many_codes_message()) {
        return $tooMany;
    }
    throttle_hit('send:' . client_ip_key(), CODE_IP_MAX_SENDS);
    clear_pending_login();

    $st = db()->prepare("SELECT * FROM users WHERE email = ? AND role = 'member' AND member_id IS NOT NULL");
    $st->execute([$email]);
    $user = $st->fetch();

    if ($user && claim_member_code($user)) {
        send_login_code($user);
    } else {
        $_SESSION['2fa_uid'] = 0;
        $_SESSION['2fa_sent'] = time();
        $_SESSION['2fa_sends'] = 1;
    }
    $_SESSION['2fa_email'] = $email;
    return null;
}

/**
 * Step 2a: create a one-time code, e-mail it and remember the pending login in the session.
 * Throws if the mail could not be sent.
 */
function send_login_code(array $user): void
{
    $code = random_code();

    db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$user['id']]);
    db()->prepare('INSERT INTO login_codes (user_id, code_hash, expires_at) VALUES (?, ?, ?)')
        ->execute([$user['id'], password_hash($code, PASSWORD_DEFAULT), time() + CODE_TTL]);

    send_mail($user['email'], t('Your login code for {club}', ['club' => club_name()]), [
        'title'    => t('Your login code'),
        'greeting' => t('Hello {name},', ['name' => $user['name']]),
        'lines'    => [t('please use the following code to sign in to the library of {club}:', ['club' => club_name()])],
        'code'     => $code,
        'after'    => [t('The code is valid for {minutes} minutes and can only be used once.', ['minutes' => intdiv(CODE_TTL, 60)])],
        'note'     => $user['role'] === 'member'
            ? t('If you did not try to sign in, you can ignore this e-mail. Nobody can sign in without this code.')
            : t('If you did not try to sign in, you can ignore this e-mail. Someone may know your password – please change it in that case.'),
    ]);

    $_SESSION['2fa_uid']   = (int)$user['id'];
    $_SESSION['2fa_sent']  = time();
    $_SESSION['2fa_sends'] = (int)($_SESSION['2fa_sends'] ?? 0) + 1;
}

function clear_pending_login(): void
{
    unset($_SESSION['2fa_uid'], $_SESSION['2fa_sent'], $_SESSION['2fa_sends'], $_SESSION['2fa_email'], $_SESSION['2fa_attempts']);
}

/** Is a sign-in waiting for its e-mail code? (2fa_uid is 0 for a member address without an account.) */
function has_pending_login(): bool
{
    return isset($_SESSION['2fa_uid']);
}

/**
 * Step 2b: check the code. Returns true on success or an error message.
 * When the pending login is no longer usable, the 2FA session is cleared.
 * $remember: member accounts stay signed in on this device ("stay signed in").
 */
function verify_login_code(string $code, bool $remember = false): true|string
{
    if (!has_pending_login()) {
        return t('Your login session has expired. Please sign in again.');
    }
    $uid = (int)$_SESSION['2fa_uid'];
    if (throttle_locked(client_ip_key())) {
        return login_failed_message();
    }
    if (!$uid) {
        // No member account with this address: answer like a wrong code
        throttle_hit(client_ip_key(), IP_MAX_FAILS);
        $_SESSION['2fa_attempts'] = (int)($_SESSION['2fa_attempts'] ?? 0) + 1;
        $left = CODE_MAX_ATTEMPTS - $_SESSION['2fa_attempts'];
        if ($left <= 0) {
            clear_pending_login();
            return t('Too many wrong codes. Please sign in again.');
        }
        return t('Invalid code. {left} attempt(s) left.', ['left' => $left]);
    }
    $user = find_user($uid);
    if (!$user || is_locked($user)) {
        db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
        clear_pending_login();
        return login_failed_message();
    }
    $st = db()->prepare('SELECT * FROM login_codes WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$uid]);
    $row = $st->fetch();

    if (!$row || (int)$row['expires_at'] < time() || (int)$row['attempts'] >= CODE_MAX_ATTEMPTS) {
        db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
        clear_pending_login();
        return t('The code has expired or too many wrong codes were entered. Please sign in again.');
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $row['code_hash'])) {
        db()->prepare('UPDATE login_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        register_login_failure($uid);
        throttle_hit(client_ip_key(), IP_MAX_FAILS);
        if (is_locked(find_user($uid) ?? ['locked_until' => PHP_INT_MAX])) {
            db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
            clear_pending_login();
            return login_failed_message();
        }
        $left = CODE_MAX_ATTEMPTS - (int)$row['attempts'] - 1;
        if ($left <= 0) {
            db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
            clear_pending_login();
            return t('Too many wrong codes. Please sign in again.');
        }
        return t('Invalid code. {left} attempt(s) left.', ['left' => $left]);
    }

    db()->prepare('DELETE FROM login_codes WHERE user_id = ?')->execute([$uid]);
    clear_pending_login();

    start_user_session($user);
    if ($remember && $user['role'] === 'member') {
        remember_login($user);
    }
    db()->prepare('UPDATE users SET last_login_at = ?, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([now(), $uid]);
    throttle_clear('fail:' . $uid);
    throttle_clear('pw:' . $uid);
    throttle_clear(client_ip_key());
    audit('user.login', 'user', $uid, $user['name'], [], $user);
    return true;
}

/**
 * Re-check the signed-in user's password before sensitive actions (users, backup, own account).
 * Wrong entries count towards the account lock like wrong login codes, so a hijacked session can't be used to
 * guess the password; when the lock is reached, the session ends.
 */
function verify_current_password(string $password): bool
{
    $user = current_user();
    if (password_verify($password, $user['password_hash'])) {
        return true;
    }
    register_login_failure((int)$user['id']);
    if (is_locked(find_user((int)$user['id']) ?? ['locked_until' => PHP_INT_MAX])) {
        logout();
        flash('error', login_failed_message());
        redirect('login');
    }
    return false;
}

function logout(): void
{
    forget_login();
    $_SESSION = [];
    session_regenerate_id(true);
}
