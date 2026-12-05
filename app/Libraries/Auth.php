<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\MemberModel;
use App\Models\RememberTokenModel;
use App\Models\ThrottleModel;
use App\Models\UserModel;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\Exceptions\RedirectException;

/**
 * Sign-in, the signed-in user and permissions. Service: service('auth').
 *
 * Roles: staff roles are 'admin' (everything) and 'viewer' (read-only: dashboard, books, loans, members).
 * 'member' accounts belong to a member (users.member_id, see MemberAccounts): they see the catalogue, can reserve
 * books and see their own loans. Staff accounts can be linked to a member as well and then borrow like members.
 *
 * Sign-in: staff use password + e-mail code. Member accounts have no password – they sign in with an e-mail code only
 * (requestMemberLoginCode()) and may stay signed in on a device for REMEMBER_DAYS ("stay signed in" cookie). The code of
 * a pending sign-in is kept (hashed) in its session, so it only works in the browser that asked for it.
 * Enforced for every page by App\Filters\PageAccess via pageAllowed().
 *
 * The member sign-in doesn't tell who has an account. An address without a member account takes the same steps as one
 * with an account – limits counted under a key of its own (addressKey()), a code that is hashed but never sent, the same
 * answers in the same order – and member codes are e-mailed after the response has been sent (AfterResponse), so not
 * even the response time differs.
 *
 * Sessions: each sign-in has an ID of its own (session "login"). Signing out blocks it, which ends the session wherever
 * it lives on – also under the session IDs CodeIgniter replaced every few minutes, which keep their data. A changed
 * password or e-mail address ends all sessions of the account (sessionFingerprint()).
 *
 * Throttling: wrong passwords block the IP address they come from, not the account – otherwise anyone who knows an
 * administrator's e-mail address could keep them locked out. Only many wrong passwords from different addresses
 * (ACCOUNT_MAX_PW_FAILS) lock the account itself. Wrong login codes count against the account itself (MAX_LOGIN_FAILS
 * within a day lock it for a day – otherwise a 6-digit code could be guessed slowly): for staff, entering a code
 * requires the password. Member accounts have no password, so anyone who knows a member's address can trigger that
 * lock – members who chose "stay signed in" are not affected.
 * Member codes are e-mailed to anyone who knows a member's address, so sending them is limited per IP address
 * (CODE_IP_MAX_SENDS, resends included), per account (CODE_MAX_SENDS, CODE_DAILY_MAX_SENDS) and for all accounts
 * together (CODE_HOURLY_BUDGET): the form can't be used to flood mailboxes or to use up the host's mail quota, which
 * staff need for their own login codes (those don't count towards the budget – they require the password).
 * Behind a proxy/CDN all visitors would share the proxy's address – see librarious.trustedProxies in .env.
 */
final class Auth
{
    public const MAX_LOGIN_FAILS      = 5;     // wrong login codes + wrong passwords in re-checks per account within 24 h → locked for 24 h
    public const IP_MAX_FAILS         = 10;    // failed sign-in attempts from one IP address before it is blocked
    public const ACCOUNT_MAX_PW_FAILS = 50;    // wrong passwords for one account (from all IP addresses) before it is locked
    public const LOCK_SECONDS         = 900;   // block duration for IP addresses and code requests (15 min)
    public const CODE_TTL             = 600;   // 2FA code lifetime (10 min)
    public const CODE_MAX_ATTEMPTS    = 5;     // wrong codes before the code is invalidated
    public const CODE_RESEND_WAIT     = 60;    // seconds between code e-mails
    public const CODE_MAX_SENDS       = 5;     // codes per login attempt
    public const SESSION_IDLE         = 3600;  // auto logout after 60 min of inactivity
    public const MIN_PASSWORD_LENGTH  = 10;
    public const CODE_IP_MAX_SENDS    = 20;    // member login codes requested from one IP address before it is blocked
    public const CODE_DAILY_MAX_SENDS = 10;    // member login codes per account within 24 hours
    public const CODE_HOURLY_BUDGET   = 50;    // member login codes per hour for all accounts together – protects the host's mail quota
    public const THROTTLE_DAY         = 86400; // window of the daily limits (the longest throttling window)
    public const REMEMBER_DAYS        = 30;    // members who chose "stay signed in" stay signed in this long after their last visit
    public const REMEMBER_COOKIE      = 'librarious_remember';
    public const REMEMBER_GRACE       = 60;    // a replaced token still works this long – for requests the browser sent at the same time

    /** Throttling key of the hourly budget for member login codes. */
    private const CODE_BUDGET_KEY = 'send:all';

    /** What addresses without an account count towards instead of the budget – it never blocks (see claimMemberCode()). */
    private const NO_ACCOUNT_BUDGET_KEY = 'send:none';

    public const ROLES = ['admin' => 'Administrator', 'viewer' => 'Read-only'];

    /** Pages read-only staff may open. */
    private const VIEWER_PAGES = ['home', 'dashboard', 'books', 'book', 'loans', 'members', 'member_view', 'member_preview', 'account', 'logout'];

    /** Pages member accounts may open. */
    private const MEMBER_PAGES = ['home', 'books', 'book', 'my_loans', 'account', 'logout'];

    /** Pages where anyone linked to a member may send forms (reserve, cancel) – these pages check every action themselves. */
    private const BORROWER_PAGES = ['book', 'my_loans'];

    /** Pages open without signing in. */
    public const PUBLIC_PAGES = ['login', 'verify', 'setup', 'set_password'];

    /** false = not loaded yet */
    private array|false|null $user = false;

    private UserModel $users;

    private ThrottleModel $throttle;

    public function __construct()
    {
        $this->users    = model(UserModel::class);
        $this->throttle = model(ThrottleModel::class);
    }

    public static function roleLabel(string $role): string
    {
        return t((self::ROLES + ['member' => 'Member'])[$role] ?? $role);
    }

    // ------------------------------------------------------------------------------------------- the signed-in user

    public function user(bool $reload = false): ?array
    {
        $session = session();
        $uid     = (int) $session->get('uid');
        if ($uid === 0) {
            return $this->user = $this->restoreRememberedLogin();
        }
        if ($this->user !== false && $this->user !== null && ! $reload && (int) $this->user['id'] === $uid) {
            return $this->user;
        }
        if (time() - (int) $session->get('last_seen') > self::SESSION_IDLE) {
            // The session ends, but a member who chose "stay signed in" is signed in again right away
            $this->clearSession();
            if ($this->user = $this->restoreRememberedLogin()) {
                return $this->user;
            }
            flash('info', t('You have been signed out due to inactivity.'));

            return null;
        }
        $user = $this->users->findUser($uid);
        // Signed out (perhaps under another session ID), account deleted, password or e-mail address changed, or a member
        // account whose member is gone → this session is over ("stay signed in" still applies where it is valid)
        if (! $this->sessionValid($user)) {
            $this->clearSession();

            return $this->user = $this->restoreRememberedLogin();
        }
        $session->set('last_seen', time());

        return $this->user = $user;
    }

    /** Does this session still belong to $user: not signed out, same password and e-mail address, member still there? */
    private function sessionValid(?array $user): bool
    {
        $session = session();
        $login   = (string) $session->get('login');

        return $user !== null && ($user['role'] !== 'member' || $user['member_id'])
            && hash_equals($this->sessionFingerprint($user), (string) $session->get('pwfp'))
            && $login !== '' && ! $this->throttle->locked(self::signedOutKey($login));
    }

    /** The member record linked to the signed-in user (if any and still active in the library). */
    public function member(): ?array
    {
        $user = $this->user();
        if (! $user || ! $user['member_id']) {
            return null;
        }
        $member = model(MemberModel::class)->findMember((int) $user['member_id']);

        return $member && ! $member['anonymised_at'] ? $member : null;
    }

    /** Is the (signed-in) user a full administrator? */
    public function isAdmin(?array $user = null): bool
    {
        $user ??= $this->user();

        return ($user['role'] ?? '') === 'admin';
    }

    /** Is the signed-in user staff (admin or read-only), not a member account? */
    public function isStaff(): bool
    {
        return isset(self::ROLES[$this->user()['role'] ?? '']);
    }

    /** Start page after sign-in: the catalogue for members (and staff in the member view), the dashboard for staff. */
    public function homePage(): string
    {
        return $this->readerMode() ? 'books' : 'dashboard';
    }

    /**
     * Does the signed-in user see the members' front end (layouts/reader.php)? Member accounts always; staff while they
     * have switched to the member view (setMemberView()) – to see the catalogue the way members do. The member view
     * only changes what is shown, not what staff may do.
     */
    public function readerMode(): bool
    {
        $role = $this->user()['role'] ?? '';

        return $role === 'member' || (isset(self::ROLES[$role]) && session('member_view') === true);
    }

    public function inMemberView(): bool
    {
        return $this->isStaff() && session('member_view') === true;
    }

    /** Staff: switch the member view on or off (kept for the session). */
    public function setMemberView(bool $on): void
    {
        $on ? session()->set('member_view', true) : session()->remove('member_view');
    }

    /** May the signed-in user open $page (and send a form to it)? */
    public function pageAllowed(string $page, bool $post): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }
        if ($this->isAdmin($user)) {
            return true;
        }
        if (in_array($page, self::BORROWER_PAGES, true) && $this->member()) {
            return true;
        }
        $pages = $user['role'] === 'viewer' ? self::VIEWER_PAGES : self::MEMBER_PAGES;

        return in_array($page, $pages, true) && (! $post || in_array($page, ['account', 'logout', 'member_preview'], true));
    }

    // ------------------------------------------------------------------------------------------- sessions

    /**
     * Fingerprint of what a session is tied to: the account's password hash and e-mail address – when either changes,
     * the account's sessions end (members have no password: for them it's the address they sign in with).
     */
    public function sessionFingerprint(array $user): string
    {
        return hash('sha256', 'librarious-session|' . $user['id'] . '|' . $user['password_hash'] . '|' . mb_strtolower((string) $user['email']));
    }

    /** Start the signed-in session for $user (after the e-mail code, or from a "stay signed in" cookie). */
    public function startSession(array $user): void
    {
        $session = session();
        $session->regenerate(true);
        $session->set(['uid' => (int) $user['id'], 'pwfp' => $this->sessionFingerprint($user), 'last_seen' => time(),
            'login' => bin2hex(random_bytes(16))]);
        // A new CSRF token for the signed-in session (also used by the forms on this very page)
        service('security')->generateHash();
        $this->user = $user;
    }

    /** Remove all data from the session and give it a new ID. */
    public function clearSession(): void
    {
        $session = session();
        $session->remove(array_keys($session->get() ?? []));
        $session->regenerate(true);
        $this->user = false;
    }

    /** Sign out: this sign-in ends – in this browser and under every session ID it had (see the class comment). */
    public function logout(): void
    {
        $login = (string) session('login');
        if ($login !== '') {
            // As long as one of those sessions could last without being used
            $this->throttle->block(self::signedOutKey($login), self::SESSION_IDLE + 300);
        }
        $this->forgetLogin();
        $this->clearSession();
        $this->user = null;
    }

    /** Throttling key that marks a sign-in as signed out. */
    private static function signedOutKey(string $login): string
    {
        return 'logout:' . hash('sha256', $login);
    }

    /** After the user changed their password or e-mail address: new session ID and fingerprint – their other sessions end. */
    public function credentialsChanged(int $userId): void
    {
        session()->regenerate(true);
        $user = $this->users->findUser($userId);
        session()->set('pwfp', $this->sessionFingerprint($user));
        $this->user = $user;
    }

    // ------------------------------------------------------------------------------------------- "stay signed in" (member accounts only)
    //
    // A random token in a cookie, stored hashed in remember_tokens. Each use replaces it with a new one (valid for
    // REMEMBER_DAYS), so a copied cookie stops working once the member's own browser has used it again. It ends with
    // signing out, when the account is removed (ON DELETE CASCADE), when it is no longer a member account or when its
    // sign-in address changes (MemberAccounts::sync()).

    private function setRememberCookie(string $value, int $expires): void
    {
        service('response')->setCookie(new Cookie(self::REMEMBER_COOKIE, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => config('Cookie')->secure,
            'httponly' => true,
            'samesite' => Cookie::SAMESITE_LAX,
            'prefix'   => '',
        ]));
    }

    private function rememberLogin(array $user): void
    {
        $token   = bin2hex(random_bytes(32));
        $expires = time() + self::REMEMBER_DAYS * 86400;
        model(RememberTokenModel::class)->insert(['user_id' => $user['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => $expires]);
        $this->setRememberCookie($token, $expires);
    }

    /** Sign in from a valid "stay signed in" cookie. Returns the user, or null (an invalid cookie is removed). */
    private function restoreRememberedLogin(): ?array
    {
        $token = (string) service('request')->getCookie(self::REMEMBER_COOKIE);
        if ($token === '') {
            return null;
        }
        $user = null;
        if (preg_match('/^[0-9a-f]{64}$/', $token)) {
            $user = model(RememberTokenModel::class)->findAccount(hash('sha256', $token));
        }
        if (! $user) {
            $this->setRememberCookie('', 1);

            return null;
        }
        // Replace the token – unless another request has just done that (then its response sets the new cookie)
        if ((int) $user['remember_expires'] > time() + self::REMEMBER_GRACE) {
            model(RememberTokenModel::class)->expireAt((int) $user['remember_id'], time() + self::REMEMBER_GRACE);
            $this->rememberLogin($user);
        }
        unset($user['remember_id'], $user['remember_expires']);
        $this->startSession($user);
        $this->users->setFields((int) $user['id'], ['last_login_at' => datetime_now()]);

        return $user;
    }

    /** Remove this browser's "stay signed in" token (signing out). */
    private function forgetLogin(): void
    {
        $token = (string) service('request')->getCookie(self::REMEMBER_COOKIE);
        if ($token !== '') {
            model(RememberTokenModel::class)->deleteByHash(hash('sha256', $token));
            $this->setRememberCookie('', 1);
        }
    }

    // ------------------------------------------------------------------------------------------- passwords and locks

    /** One generic message for every failure so attackers can't tell whether an account exists or is locked. */
    public static function loginFailedMessage(): string
    {
        return t('Sign-in failed. Please check your e-mail address and password. After repeated failed attempts, sign-in is blocked temporarily – for up to a day.');
    }

    /**
     * Account locked – by MAX_LOGIN_FAILS wrong codes / password re-checks within a day, or by many wrong passwords from
     * different IP addresses? (users.locked_until is no longer set by the app; it is still honoured for older locks.)
     * For an address without an account, $user is ['id' => its addressKey(), 'locked_until' => null].
     * A test version leaves out the lock by wrong codes: its demo sign-ins are public, so one visitor typing wrong codes
     * would lock the demo accounts for everyone for a day. Wrong codes still block the IP address (IP_MAX_FAILS).
     */
    public function isLocked(array $user): bool
    {
        return ($user['locked_until'] && (int) $user['locked_until'] > time())
            || (isset($user['id']) && ($this->throttle->locked('pw:' . $user['id'])
                || (! test_mode() && $this->throttle->locked('fail:' . $user['id']))));
    }

    /**
     * Count a wrong login code or a wrong password in a re-check, for an account ($key: its ID) or an address without
     * one (addressKey()). After MAX_LOGIN_FAILS within 24 hours it is locked for 24 hours – a 6-digit code then allows a
     * handful of guesses a day. A successful sign-in resets the count.
     */
    private function registerLoginFailure(string $key): void
    {
        $this->throttle->hit('fail:' . $key, self::MAX_LOGIN_FAILS, self::THROTTLE_DAY);
    }

    /** Throttling key of the client address; IPv6 addresses are grouped by /64 (one connection usually owns a whole /64). */
    public function clientIpKey(): string
    {
        $ip  = service('request')->getIPAddress(); // behind a proxy: see librarious.trustedProxies
        $bin = @inet_pton($ip);

        return 'ip:' . ($bin !== false && strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) . '/64' : $ip);
    }

    public function throttleLocked(string $key): bool
    {
        return $this->throttle->locked($key);
    }

    public function throttleHit(string $key, int $max, int $window = self::LOCK_SECONDS): bool
    {
        return $this->throttle->hit($key, $max, $window);
    }

    /**
     * Re-check the signed-in user's password before sensitive actions (users, backup, own account).
     * Wrong entries count towards the account lock like wrong login codes, so a hijacked session can't be used to
     * guess the password; when the lock is reached, the session ends (redirect to the sign-in page).
     *
     * @throws RedirectException when the account got locked
     */
    public function verifyCurrentPassword(string $password): bool
    {
        $user = $this->user();
        if (password_verify($password, $user['password_hash'])) {
            return true;
        }
        $this->registerLoginFailure((string) $user['id']);
        if ($this->isLocked($this->users->findUser((int) $user['id']) ?? ['locked_until' => PHP_INT_MAX])) {
            $this->logout();
            flash('error', self::loginFailedMessage());

            throw new RedirectException(redirect()->to(url('login'))->withCookies());
        }

        return false;
    }

    // ------------------------------------------------------------------------------------------- signing in

    /**
     * Staff, step 1: check e-mail + password. Returns the user row on success, an error message otherwise.
     * The failure counters are NOT reset here – only after the e-mail code was entered correctly.
     */
    public function attemptLogin(string $email, string $password): array|string
    {
        $ip = $this->clientIpKey();
        if ($this->throttle->locked($ip)) {
            return self::loginFailedMessage(); // blocked address: the password isn't even checked
        }
        $user = $this->users->findByEmail($email);
        if (! $user) {
            password_hash($password, PASSWORD_DEFAULT); // costs about the same as a verify → no timing hint
            $this->throttle->hit($ip, self::IP_MAX_FAILS, self::LOCK_SECONDS);

            return self::loginFailedMessage();
        }
        $valid = password_verify($password, $user['password_hash']); // always verify → equal timing for locked accounts
        if ($this->isLocked($user) || ! $valid) {
            $this->throttle->hit($ip, self::IP_MAX_FAILS, self::LOCK_SECONDS);
            if (! $valid) {
                $this->throttle->hit('pw:' . $user['id'], self::ACCOUNT_MAX_PW_FAILS, self::LOCK_SECONDS);
            }

            return self::loginFailedMessage();
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->setFields((int) $user['id'], ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
        }

        return $user;
    }

    /** Random 6-digit code (login codes, e-mail confirmation). */
    public static function randomCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Generic message when too many member login codes were requested (from this IP address, or by everyone together) –
     * doesn't tell whether the address has an account. Null if codes may be requested.
     */
    private function tooManyCodesMessage(): ?string
    {
        return match (true) {
            $this->throttle->locked(self::CODE_BUDGET_KEY) => t('Too many login codes were requested. Please try again in {minutes} minutes.', ['minutes' => 60]),
            $this->throttle->locked($this->clientIpKey()), $this->throttle->locked('send:' . $this->clientIpKey())
                => t('Too many login codes were requested. Please try again in {minutes} minutes.', ['minutes' => intdiv(self::LOCK_SECONDS, 60)]),
            default => null,
        };
    }

    /** Count a member code request from this IP address (resends count like new requests). */
    private function countCodeRequest(): void
    {
        $this->throttle->hit('send:' . $this->clientIpKey(), self::CODE_IP_MAX_SENDS, self::LOCK_SECONDS);
    }

    /**
     * The key an address without a member account counts its limits under, instead of an account's ID: a keyed hash, so
     * the throttling table doesn't list the addresses people tried.
     */
    private static function addressKey(string $email): string
    {
        return 'a' . substr(hash_hmac('sha256', mb_strtolower($email), 'librarious-address|' . config('Encryption')->key), 0, 32);
    }

    /**
     * May the member account $user – or the address without one, under $key – get a login code now? Counts the code if
     * so. No if it is locked or one of its limits (CODE_MAX_SENDS, CODE_DAILY_MAX_SENDS) or the hourly budget for all
     * accounts is reached. An address without an account takes the same checks and writes, only counting towards a key
     * that never blocks instead of the budget – so this takes as long either way. One write transaction: two requests
     * can't both slip under a limit.
     */
    private function claimMemberCode(?array $user, string $key): bool
    {
        // A test version e-mails nothing, so there are no mailboxes or mail quota to protect – and its demo address is
        // public: these limits would be used up by visitors within minutes, and the code would no longer appear for
        // anyone. The limits per IP address (tooManyCodesMessage()) still apply; so does a lock (isLocked() leaves out
        // the one by wrong codes in a test version).
        if (test_mode()) {
            return ! $this->isLocked($user ?? ['id' => $key, 'locked_until' => null]);
        }
        $budget = $user ? self::CODE_BUDGET_KEY : self::NO_ACCOUNT_BUDGET_KEY;

        return transaction(function () use ($user, $key, $budget): bool {
            if ($this->isLocked($user ?? ['id' => $key, 'locked_until' => null]) || $this->throttle->locked('send:' . $key)
                || $this->throttle->locked('sendday:' . $key) || $this->throttle->locked($budget)) {
                return false;
            }
            $this->throttle->hit('send:' . $key, self::CODE_MAX_SENDS, self::LOCK_SECONDS);
            $this->throttle->hit('sendday:' . $key, self::CODE_DAILY_MAX_SENDS, self::THROTTLE_DAY);
            if ($this->throttle->hit($budget, $user ? self::CODE_HOURLY_BUDGET : PHP_INT_MAX, 3600)) {
                log_error('More than ' . self::CODE_HOURLY_BUDGET . ' member login codes were requested within an hour – possibly an attack on '
                    . 'the sign-in form. Member login codes are paused for an hour; staff can still sign in.');
            }

            return true;
        });
    }

    /**
     * Members, step 1: e-mail a login code to the member account with this address. Returns null, or an error message if
     * too many codes were requested (from this IP address, or by everyone together). Every address gets the same answer
     * in the same time, account or not (see the class comment). Staff accounts never get a code here – they sign in with
     * their password.
     */
    public function requestMemberLoginCode(string $email): ?string
    {
        if ($tooMany = $this->tooManyCodesMessage()) {
            return $tooMany;
        }
        $this->countCodeRequest();
        $this->clearPendingLogin();
        session()->set('2fa_email', $email);
        $this->issueMemberCode($email);

        return null;
    }

    /** Members: a new code for the pending sign-in, limited like the first one. Returns null or an error message. */
    public function resendMemberLoginCode(): ?string
    {
        if ($tooMany = $this->tooManyCodesMessage()) {
            return $tooMany;
        }
        $this->countCodeRequest(); // resends count like new requests
        $this->issueMemberCode((string) session('2fa_email'));

        return null;
    }

    /**
     * A login code for the address $email, counted against its limits and kept for the pending sign-in. Only a member
     * account within its limits gets it by e-mail (after the response); otherwise nobody receives it – with the same work.
     */
    private function issueMemberCode(string $email): void
    {
        $user    = $this->users->findMemberAccountByEmail($email);
        $key     = $user ? (string) $user['id'] : self::addressKey($email);
        $account = $this->claimMemberCode($user, $key) ? $user : null;
        $code    = self::randomCode();
        $this->setPendingCode($account ? (int) $account['id'] : 0, $key, $account ? $code : null);
        $mail = function () use ($account, $code): void {
            if ($account) {
                $this->mailLoginCode($account, $code);
            }
        };
        // A test version shows the code on this very page instead of e-mailing it
        test_mode() ? $mail() : AfterResponse::run($mail, 'Sending member login code');
    }

    /**
     * Staff, step 2a: e-mail a login code and keep it for the pending sign-in. Throws if the mail could not be sent – staff
     * entered their password first, so the code goes out right away and a failure may show.
     */
    public function sendLoginCode(array $user): void
    {
        $code = self::randomCode();
        $this->mailLoginCode($user, $code);
        $this->setPendingCode((int) $user['id'], (string) $user['id'], $code);
    }

    /**
     * The pending sign-in in the session: the account (0 if none), the key its limits count under, the code – hashed;
     * without $code one that no code matches – and how long it is valid.
     */
    private function setPendingCode(int $uid, string $key, ?string $code): void
    {
        session()->set([
            '2fa_uid'      => $uid,
            '2fa_key'      => $key,
            '2fa_code'     => password_hash($code ?? bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            '2fa_expires'  => time() + self::CODE_TTL,
            '2fa_attempts' => 0,
            '2fa_sent'     => time(),
            '2fa_sends'    => (int) session('2fa_sends') + 1,
        ]);
    }

    /** The e-mail with a login code. Throws if it could not be sent. */
    private function mailLoginCode(array $user, string $code): void
    {
        service('mailer')->send($user['email'], t('Your login code for {club}', ['club' => club_name()]), [
            'title'    => t('Your login code'),
            'greeting' => t('Hello {name},', ['name' => $user['name']]),
            'lines'    => [t('please use the following code to sign in to the library of {club}:', ['club' => club_name()])],
            'code'     => $code,
            'after'    => [t('The code is valid for {minutes} minutes and can only be used once.', ['minutes' => intdiv(self::CODE_TTL, 60)])],
            'note'     => $user['role'] === 'member'
                ? t('If you did not try to sign in, you can ignore this e-mail. Nobody can sign in without this code.')
                : t('If you did not try to sign in, you can ignore this e-mail. Someone may know your password – please change it in that case.'),
        ]);
    }

    public function clearPendingLogin(): void
    {
        session()->remove(['2fa_uid', '2fa_key', '2fa_code', '2fa_expires', '2fa_attempts', '2fa_sent', '2fa_sends', '2fa_email']);
    }

    /** Is a sign-in waiting for its e-mail code? */
    public function hasPendingLogin(): bool
    {
        return session()->has('2fa_key');
    }

    /**
     * Step 2b: check the code. Returns true on success or an error message; when the pending sign-in can't be used any
     * more, it is cleared. $remember: member accounts stay signed in on this device ("stay signed in").
     * A pending sign-in without an account behind it (2fa_uid 0) goes through the same steps and gets the same answers –
     * its code just never matches.
     */
    public function verifyLoginCode(string $code, bool $remember = false): true|string
    {
        if (! $this->hasPendingLogin()) {
            return t('Your login session has expired. Please sign in again.');
        }
        $ip = $this->clientIpKey();
        if ($this->throttle->locked($ip)) {
            return self::loginFailedMessage();
        }
        $session = session();
        $uid     = (int) $session->get('2fa_uid');
        $key     = (string) $session->get('2fa_key');
        $user    = $this->users->findUser($uid); // looked up without an account too (0), so this takes as long
        $locks   = $user ?? ['id' => $key, 'locked_until' => null];
        if (($uid !== 0 && ! $user) || $this->isLocked($locks)) {
            $this->clearPendingLogin();

            return self::loginFailedMessage();
        }
        $attempts = (int) $session->get('2fa_attempts');
        if ((int) $session->get('2fa_expires') < time() || $attempts >= self::CODE_MAX_ATTEMPTS) {
            $this->clearPendingLogin();

            return t('The code has expired or too many wrong codes were entered. Please sign in again.');
        }
        // Checked in full even without an account – the hash takes its time either way
        $valid = preg_match('/^\d{6}$/', $code) === 1 && password_verify($code, (string) $session->get('2fa_code'));
        if (! $valid || ! $user) {
            $session->set('2fa_attempts', ++$attempts);
            $this->registerLoginFailure($key);
            $this->throttle->hit($ip, self::IP_MAX_FAILS, self::LOCK_SECONDS);
            if ($this->isLocked($locks)) {
                $this->clearPendingLogin();

                return self::loginFailedMessage();
            }
            $left = self::CODE_MAX_ATTEMPTS - $attempts;
            if ($left <= 0) {
                $this->clearPendingLogin();

                return t('Too many wrong codes. Please sign in again.');
            }

            return t('Invalid code. {left} attempt(s) left.', ['left' => $left]);
        }

        $this->clearPendingLogin();
        $this->startSession($user);
        if ($remember && $user['role'] === 'member') {
            $this->rememberLogin($user);
        }
        $this->users->setFields($uid, ['last_login_at' => datetime_now(), 'failed_logins' => 0, 'locked_until' => null]);
        $this->throttle->clear('fail:' . $uid);
        $this->throttle->clear('pw:' . $uid);
        $this->throttle->clear($ip);
        audit('user.login', 'user', $uid, $user['name'], [], $user);

        return true;
    }
}
