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
        // Member sign-in: 2fa_email is what was entered; 2fa_uid is 0 if no code went to a member account (not revealed –
        // the steps and answers are the same, see App\Libraries\Auth)
        $session     = session();
        $memberLogin = $session->has('2fa_email');
        $user        = model(UserModel::class)->findUser((int) $session->get('2fa_uid'));
        if (! $user && ! $memberLogin) {
            $this->auth->clearPendingLogin();

            return $this->redirectTo('login');
        }
        $backToLogin = fn () => $this->redirectTo('login', $memberLogin ? [] : ['mode' => 'password']);
        $error       = null;

        if ($this->isPost()) {
            if (post('action') === 'resend') {
                $wait = Auth::CODE_RESEND_WAIT - (time() - (int) $session->get('2fa_sent'));
                if (! $memberLogin && $this->auth->isLocked($user)) {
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
                } elseif ($memberLogin) {
                    // Limited per address and in total – and the same steps with or without an account behind it
                    $tooMany = $this->auth->resendMemberLoginCode();
                    flash($tooMany === null ? 'success' : 'error', $tooMany ?? t('A new code has been sent.'));
                } else {
                    // Staff entered their password: the code goes out right away, and a failure may show
                    try {
                        $this->auth->sendLoginCode($user);
                        flash('success', t('A new code has been sent.'));
                    } catch (Throwable $ex) {
                        log_error('Resending login code failed', $ex);
                        flash('error', t('The code could not be sent. Please try again later.'));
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
