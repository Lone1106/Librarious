<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\LoanModel;
use App\Models\MemberModel;
use App\Models\RememberTokenModel;
use App\Models\UserModel;
use Throwable;

/**
 * Member accounts: members sign in to browse the catalogue, reserve books and see their loans.
 *
 * Administrators invite a member from the member's page. That creates a user with role 'member' linked to the
 * member record (users.member_id) and mails a link to the sign-in page. Member accounts have no password: they sign
 * in with their e-mail address and a code sent to it (see Auth::requestMemberLoginCode()).
 * If a staff account with the member's e-mail address already exists, it is linked instead – staff can borrow too.
 */
final class MemberAccounts
{
    private UserModel $users;

    public function __construct()
    {
        $this->users = model(UserModel::class);
    }

    /** The account linked to a member, or null. */
    public function account(int $memberId): ?array
    {
        return $this->users->accountOf($memberId);
    }

    /** Account state for display: none, invited (never signed in yet), active, staff (linked staff account). */
    public static function state(?array $account): string
    {
        if (! $account) {
            return 'none';
        }
        if ($account['role'] !== 'member') {
            return 'staff';
        }

        return $account['last_login_at'] ? 'active' : 'invited';
    }

    /**
     * Invite a member (again).
     *
     * @return array{bool, string} [true, success message] or [false, error message]
     */
    public function invite(array $member): array
    {
        if (! MemberModel::canBorrow($member)) {
            return [false, t('Former members cannot get an account.')];
        }
        $email = mb_strtolower(trim((string) $member['email']));
        if (! valid_email($email)) {
            return [false, t('The member needs a valid e-mail address for an account.')];
        }
        $account = $this->account((int) $member['id']);
        if ($account && $account['role'] !== 'member') {
            return [false, t('This member is linked to a staff account, which signs in with its own password.')];
        }

        if (! $account) {
            $existing = $this->users->findByEmail($email);
            if ($existing && $existing['member_id']) {
                return [false, t('The e-mail address {email} is already used by another account.', ['email' => $email])];
            }
            if ($existing) {
                // A staff user with the same address: link it, no invitation needed
                $this->users->setFields((int) $existing['id'], ['member_id' => $member['id']]);
                audit('member.account_linked', 'member', (int) $member['id'], MemberModel::displayName($member), ['account' => $existing['name']]);

                return [true, t('{name} already has a staff account with this e-mail address. It has been linked to the member, so they can borrow books with it.', ['name' => $existing['name']])];
            }
            $id      = $this->users->createUser(MemberModel::displayName($member), $email, '', 'member', (int) $member['id']);
            $account = $this->users->findUser($id);
        }

        try {
            service('mailer')->send($account['email'], t('Your invitation to the library of {club}', ['club' => club_name()]), [
                'title'    => t('Welcome to the library'),
                'greeting' => t('Hello {name},', ['name' => $member['first_name']]),
                'lines'    => [t('you can now use the library of {club} online: browse the catalogue, reserve books and see what you have borrowed.', ['club' => club_name()])],
                'button'   => [t('Sign in'), url('login')],
                'after'    => [t('You sign in with this e-mail address ({email}). You don\'t need a password: each time, we send you a code by e-mail.', ['email' => $account['email']])],
                'note'     => t('If you did not expect this e-mail, you can ignore it.'),
            ]);
        } catch (Throwable $ex) {
            log_error('Sending member invitation failed', $ex);

            return [false, t('The e-mail could not be sent. Please check the mail configuration (Settings → E-mail).')];
        }
        audit('member.invited', 'member', (int) $member['id'], MemberModel::displayName($member));

        return [true, t('An invitation has been sent to {email}.', ['email' => $account['email']])];
    }

    /**
     * Remove a member's access: member accounts are deleted, linked staff accounts only unlinked.
     * Open reservations are cancelled (books already lent stay lent).
     */
    public function revokeAccess(array $member, ?array $by = null): void
    {
        $account = $this->account((int) $member['id']);
        if ($account) {
            if ($account['role'] === 'member') {
                $this->users->remove((int) $account['id']);
            } else {
                $this->users->setFields((int) $account['id'], ['member_id' => null]);
            }
            audit('member.access_revoked', 'member', (int) $member['id'], MemberModel::displayName($member), [], $by);
        }
        model(LoanModel::class)->cancelMemberReservations((int) $member['id'], $by);
    }

    /**
     * Check before saving a member: may the new e-mail address be used for the linked account?
     * Returns an error message or null.
     */
    public function emailProblem(int $memberId, string $email): ?string
    {
        $account = $this->account($memberId);
        if (! $account || $account['role'] !== 'member') {
            return null;
        }
        if ($email === '') {
            return t('This member has an account – the e-mail address is needed to sign in.');
        }

        return $this->users->emailTaken(mb_strtolower($email), (int) $account['id'])
            ? t('The e-mail address {email} is already used by another account.', ['email' => $email])
            : null;
    }

    /**
     * After a member was saved (member form or CSV import): former members lose their access (account and open
     * reservations); otherwise name and sign-in address of the member account follow the member record – a new address
     * signs the account out everywhere. Check emailProblem() before saving.
     */
    public function sync(int $memberId): void
    {
        $member = model(MemberModel::class)->findMember($memberId);
        if (! $member) {
            return;
        }
        if (! MemberModel::canBorrow($member)) {
            $this->revokeAccess($member);

            return;
        }
        $account = $this->account($memberId);
        if ($account && $account['role'] === 'member') {
            $email = mb_strtolower((string) $member['email']);
            $this->users->setFields((int) $account['id'], ['name' => MemberModel::displayName($member), 'email' => $email]);
            // A new sign-in address ends the account's sessions (Auth::sessionFingerprint()) and "stay signed in" on every
            // device – whoever got in through the old address is out
            if ($email !== mb_strtolower((string) $account['email'])) {
                model(RememberTokenModel::class)->deleteForUser((int) $account['id']);
            }
        }
    }
}
