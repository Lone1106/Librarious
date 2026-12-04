<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Models\UserModel;
use Throwable;

/**
 * Signing in and out. Members (default): e-mail address only, then a code by e-mail. Staff (?mode=password):
 * password + code. Throttling and the code checks are in App\Libraries\Auth.
 */
class Login extends BaseController
{
    public function login()
    {
        if ($this->auth->user()) {
            return $this->redirectHome();
        }
        $staff = query('mode') === 'password';
        $error = null;
        $email = '';

        if ($this->isPost()) {
            $email = mb_strtolower(post('email'));

            if ($staff) {
                $result = $this->auth->attemptLogin($email, post_raw('password'));
                if (is_array($result)) {
                    $this->auth->clearPendingLogin();

                    try {
                        $this->auth->sendLoginCode($result);

                        return $this->redirectTo('verify');
                    } catch (Throwable $ex) {
                        log_error('Sending login code failed', $ex);
                        $error = t('The login code could not be sent by e-mail. Please check the mail configuration or contact your administrator.');
                    }
                } else {
                    $error = $result;
                }
            } elseif (! valid_email($email)) {
                $error = t('Please enter a valid e-mail address.');
            } else {
                try {
                    $error = $this->auth->requestMemberLoginCode($email);
                    if ($error === null) {
                        return $this->redirectTo('verify');
                    }
                } catch (Throwable $ex) {
                    $this->auth->clearPendingLogin();
                    log_error('Sending member login code failed', $ex);
                    $error = t('The login code could not be sent by e-mail. Please try again later or contact the library.');
                }
            }
        }

        return view('auth/login', ['title' => t('Sign in'), 'staff' => $staff, 'error' => $error, 'email' => $email]);
    }

    /** Step 2 of signing in: enter the code sent by e-mail (staff after their password, members right away). */
    public function verify()
    {
        if ($this->auth->user()) {
            return $this->redirectHome();
        }
        if (! $this->auth->hasPendingLogin()) {
            return $this->redirectTo('login');
        }
        // Member sign-in: 2fa_email is what was entered; 2fa_uid is 0 if no member account has that address (not revealed)
        $session     = session();
        $memberLogin = $session->has('2fa_email');
        $user        = $session->get('2fa_uid') ? model(UserModel::class)->findUser((int) $session->get('2fa_uid')) : null;
        if (! $user && ! $memberLogin) {
            $this->auth->clearPendingLogin();

            return $this->redirectTo('login');
        }
        $backToLogin = fn () => $this->redirectTo('login', $memberLogin ? [] : ['mode' => 'password']);
        $error       = null;

        if ($this->isPost()) {
            if (post('action') === 'resend') {
                $wait = Auth::CODE_RESEND_WAIT - (time() - (int) $session->get('2fa_sent'));
                if ($user && $this->auth->isLocked($user)) {
                    $this->auth->clearPendingLogin();
                    flash('error', Auth::loginFailedMessage());

                    return $backToLogin();
                }
                if ((int) $session->get('2fa_sends') >= Auth::CODE_MAX_SENDS) {
                    $this->auth->clearPendingLogin();
                    flash('error', t('Too many codes requested. Please sign in again.'));

                    return $backToLogin();
                }
                if ($wait > 0) {
                    flash('error', t('Please wait {seconds} seconds before requesting a new code.', ['seconds' => $wait]));
                } elseif ($memberLogin && ($tooMany = $this->auth->tooManyCodesMessage())) {
                    flash('error', $tooMany);
                } else {
                    if ($memberLogin) {
                        $this->auth->countCodeRequest(); // resends count like new requests
                    }
                    // Staff codes need the password first; member codes are limited per account and in total
                    if ($user && ($user['role'] !== 'member' || $this->auth->claimMemberCode($user))) {
                        try {
                            $this->auth->sendLoginCode($user);
                            flash('success', t('A new code has been sent.'));
                        } catch (Throwable $ex) {
                            log_error('Resending login code failed', $ex);
                            flash('error', t('The code could not be sent. Please try again later.'));
                        }
                    } else {
                        // No account behind this address, or one of its limits is reached: behave as if a code was sent
                        $session->set(['2fa_sent' => time(), '2fa_sends' => (int) $session->get('2fa_sends') + 1]);
                        flash('success', t('A new code has been sent.'));
                    }
                }

                return $this->redirectTo('verify');
            }

            $result = $this->auth->verifyLoginCode((string) preg_replace('/\D/', '', post('code')), $memberLogin && post('remember') === '1');
            if ($result === true) {
                flash('success', t('Welcome back, {name}!', ['name' => $user['name']]));

                return $this->redirectHome();
            }
            if (! $this->auth->hasPendingLogin()) {
                flash('error', $result);

                return $backToLogin();
            }
            $error = $result;
        }

        return view('auth/verify', [
            'title'       => t('Enter login code'),
            'memberLogin' => $memberLogin,
            'email'       => $memberLogin ? (string) $session->get('2fa_email') : mask_email((string) $user['email']),
            'error'       => $error,
            'backToLogin' => url('login', $memberLogin ? [] : ['mode' => 'password']),
        ]);
    }

    /** Target of password links from older invitations. Members no longer have a password – they sign in with an e-mail code. */
    public function setPassword()
    {
        return view('auth/set_password', ['title' => t('No password needed')]);
    }

    public function logout()
    {
        if (! $this->isPost()) {
            return $this->redirectTo('dashboard');
        }
        $staff = $this->auth->isStaff();
        $this->auth->logout();
        flash('success', t('You have been signed out.'));

        return $this->redirectTo('login', $staff ? ['mode' => 'password'] : []);
    }
}
