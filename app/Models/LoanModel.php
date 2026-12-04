<?php

declare(strict_types=1);

namespace App\Models;

use App\Libraries\Maintenance;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use Throwable;

/**
 * Loans. The state of a copy is derived from its open loan (at most one, enforced by a unique index):
 *   available – no open loan
 *   reserved  – a member reserved it; it waits for pickup until pickup_until
 *   lent      – handed over; due back on due_at (overdue after that)
 * Closed loans (returned / cancelled / expired) form the lending history.
 */
class LoanModel extends Model
{
    protected $table         = 'loans';
    protected $returnType    = 'array';
    protected $allowedFields = ['copy_id', 'member_id', 'status', 'reserved_at', 'pickup_until', 'lent_at', 'due_at',
        'returned_at', 'reminder_sent_at', 'overdue_sent_at'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    /** Loans in these states block a copy. */
    public const OPEN_STATUSES = ['reserved', 'lent'];

    /** The same as SQL condition, for subqueries. */
    public const OPEN_SQL = "status IN ('reserved', 'lent')";

    /** After this many days, returned loans are detached from the member – a reading history is personal data. */
    public const HISTORY_DAYS = 365;

    /** Lending settings: key → [default, min, max, label]. Stored in the settings table, edited under Settings. */
    public const SETTINGS = [
        'loan_days'     => [28, 1, 365, 'Loan period (days)'],
        'pickup_days'   => [7, 1, 60, 'Pickup period for reservations (days)'],
        'max_loans'     => [5, 1, 99, 'Max. books per member'],
        'reminder_days' => [2, 0, 30, 'Reminder before due date (days)'],
    ];

    public const STATES = [
        'available' => 'Available', 'reserved' => 'Reserved', 'lent' => 'Lent', 'overdue' => 'Overdue',
        'returned'  => 'Returned', 'cancelled' => 'Cancelled', 'expired' => 'Expired',
    ];

    public static function setting(string $key): int
    {
        [$default, $min, $max] = self::SETTINGS[$key];
        $v                     = setting($key, (string) $default);

        return ctype_digit($v) ? max($min, min($max, (int) $v)) : $default;
    }

    /** State of a loan row (or a copy row joined with its open loan): available, reserved, lent or overdue. */
    public static function state(array $row): string
    {
        $status = $row['loan_status'] ?? $row['status'] ?? null;

        return match ($status) {
            'reserved' => 'reserved',
            'lent'     => $row['due_at'] < date('Y-m-d') ? 'overdue' : 'lent',
            null       => 'available',
            default    => (string) $status,
        };
    }

    /** Book label for the change log and mails: "Title (no. 12)". */
    public static function bookLabel(array $loan): string
    {
        return TitleModel::label($loan) . ' (' . t('no. {no}', ['no' => $loan['inventory_no']]) . ')';
    }

    public static function memberLabel(array $loan): ?string
    {
        if (! $loan['member_id']) {
            return null;
        }

        return $loan['anonymised_at'] ? null : trim($loan['first_name'] . ' ' . $loan['last_name']);
    }

    public static function dueDate(): string
    {
        return date('Y-m-d', strtotime('+' . self::setting('loan_days') . ' days'));
    }

    // ------------------------------------------------------------------------------------------- finding

    /** Loans (alias l) with their copy (c), title (t) and member (m). */
    private function withDetails(string $select = 'l.*, c.inventory_no, c.title_id, t.title, t.subtitle, m.first_name, m.last_name, m.email, m.anonymised_at'): BaseBuilder
    {
        return $this->db->table('loans l')->select($select)
            ->join('copies c', 'c.id = l.copy_id')
            ->join('titles t', 't.id = c.title_id')
            ->join('members m', 'm.id = l.member_id', 'left');
    }

    /** A loan with copy, title and member data. */
    public function findLoan(int $id): ?array
    {
        return $this->withDetails()->where('l.id', $id)->get()->getRowArray();
    }

    public function memberOpenLoans(int $memberId): int
    {
        return $this->where('member_id', $memberId)->whereIn('status', self::OPEN_STATUSES)->countAllResults();
    }

    /** Number of books a member currently has (lent, not returned). */
    public function memberLentCount(int $memberId): int
    {
        return $this->where('member_id', $memberId)->where('status', 'lent')->countAllResults();
    }

    /** Loans of a member, newest first. $open: only reserved/lent, otherwise only closed ones. */
    public function memberLoans(int $memberId, bool $open, int $limit = 50): array
    {
        $loans = $this->db->table('loans l')
            ->select('l.*, c.inventory_no, c.title_id, t.title, t.subtitle, t.authors, t.cover')
            ->join('copies c', 'c.id = l.copy_id')->join('titles t', 't.id = c.title_id')
            ->where('l.member_id', $memberId);
        $open
            ? $loans->whereIn('l.status', self::OPEN_STATUSES)->orderBy("l.status = 'reserved' DESC, COALESCE(l.due_at, l.pickup_until)", '', false)
            : $loans->whereNotIn('l.status', self::OPEN_STATUSES)->orderBy('l.id', 'DESC');

        return $loans->limit($limit)->get()->getResultArray();
    }

    /** The member's own open loan of a title, or null. */
    public function memberLoanOfTitle(int $memberId, int $titleId): ?array
    {
        return $this->db->table('loans l')->select('l.*')->join('copies c', 'c.id = l.copy_id')
            ->where('c.title_id', $titleId)->where('l.member_id', $memberId)->whereIn('l.status', self::OPEN_STATUSES)
            ->get()->getRowArray();
    }

    /** Closed loans of a title, newest first. */
    public function titleHistory(int $titleId, int $limit = 20): array
    {
        return $this->db->table('loans l')->select('l.*, c.inventory_no, m.first_name, m.last_name, m.anonymised_at')
            ->join('copies c', 'c.id = l.copy_id')->join('members m', 'm.id = l.member_id', 'left')
            ->where('c.title_id', $titleId)->whereNotIn('l.status', self::OPEN_STATUSES)
            ->orderBy('l.id', 'DESC')->limit($limit)->get()->getResultArray();
    }

    // ------------------------------------------------------------------------------------------- lists for staff

    /** Numbers for the dashboard. */
    public function dashboardStats(): array
    {
        return [
            'titles'   => model(TitleModel::class)->total(),
            'lent'     => $this->where('status', 'lent')->countAllResults(),
            'reserved' => $this->where('status', 'reserved')->countAllResults(),
            'overdue'  => $this->where('status', 'lent')->where('due_at <', date('Y-m-d'))->countAllResults(),
            'members'  => model(MemberModel::class)->activeCount(),
        ];
    }

    /** Reservations waiting for pickup, earliest deadline first. */
    public function waitingForPickup(int $limit): array
    {
        return $this->withDetails()->where('l.status', 'reserved')->orderBy('l.pickup_until')->orderBy('l.id')
            ->limit($limit)->get()->getResultArray();
    }

    /** Overdue loans, longest overdue first. */
    public function overdue(int $limit): array
    {
        return $this->withDetails()->where('l.status', 'lent')->where('l.due_at <', date('Y-m-d'))
            ->orderBy('l.due_at')->orderBy('l.id')->limit($limit)->get()->getResultArray();
    }

    /** Counters of the tabs on the loans page. */
    public function tabCounts(): array
    {
        return [
            'reserved' => $this->where('status', 'reserved')->countAllResults(),
            'lent'     => $this->where('status', 'lent')->countAllResults(),
            'overdue'  => $this->where('status', 'lent')->where('due_at <', date('Y-m-d'))->countAllResults(),
        ];
    }

    /** The loans page for a view (reserved, lent, overdue, history) and a search, as a query to count and page through. */
    public function listQuery(string $view, string $q): BaseBuilder
    {
        $list = $this->withDetails('l.*, c.inventory_no, c.title_id, t.title, t.subtitle, t.authors, m.first_name, m.last_name, m.member_no, m.anonymised_at');
        match ($view) {
            'reserved' => $list->where('l.status', 'reserved'),
            'lent'     => $list->where('l.status', 'lent'),
            'overdue'  => $list->where('l.status', 'lent')->where('l.due_at <', date('Y-m-d')),
            default    => $list->whereNotIn('l.status', self::OPEN_STATUSES),
        };
        if ($q !== '') {
            $search = mb_strtolower($q);
            $list->groupStart()
                ->like('fold(t.title)', $search)->orLike('fold(t.authors)', $search)->orWhere('c.inventory_no', $q)
                ->orLike("fold(m.first_name || ' ' || m.last_name)", $search)->orWhere('m.member_no', $q)
                ->groupEnd();
        }

        return $list;
    }

    /** One page of the loans list (count it first with countAllResults(false)). */
    public function listPage(BaseBuilder $list, string $view, int $limit, int $offset): array
    {
        match ($view) {
            'reserved'        => $list->orderBy('l.pickup_until')->orderBy('l.id'),
            'lent', 'overdue' => $list->orderBy('l.due_at')->orderBy('l.id'),
            default           => $list->orderBy('l.id', 'DESC'),
        };

        return $list->limit($limit, $offset)->get()->getResultArray();
    }

    // ------------------------------------------------------------------------------------------- lending

    /** Why $member can't borrow (another copy of) a title right now – or null if they can. */
    public function borrowProblem(array $member, int $titleId): ?string
    {
        if (! MemberModel::canBorrow($member)) {
            return t('Former members cannot borrow books.');
        }
        if ($this->memberOpenLoans((int) $member['id']) >= self::setting('max_loans')) {
            return t('The limit of {max} books (borrowed and reserved) has been reached.', ['max' => self::setting('max_loans')]);
        }
        $hasTitle = $this->db->table('loans l')->join('copies c', 'c.id = l.copy_id')
            ->where('c.title_id', $titleId)->where('l.member_id', $member['id'])->whereIn('l.status', self::OPEN_STATUSES)
            ->countAllResults() > 0;

        return $hasTitle ? t('This book is already reserved for or borrowed by this member.') : null;
    }

    /**
     * Reserve any available copy of a title for a member (online, by the member). Returns the loan id or an error message.
     * Runs in a write transaction, so two members can't get the same copy.
     */
    public function reserve(array $member, array $title): int|string
    {
        $pickup = date('Y-m-d', strtotime('+' . self::setting('pickup_days') . ' days'));
        $result = transaction(function () use ($member, $title, $pickup): int|string {
            if ($problem = $this->borrowProblem($member, (int) $title['id'])) {
                return $problem;
            }
            $copy = $this->db->table('copies c')->select('c.*')->where('c.title_id', $title['id'])
                ->where('NOT EXISTS (SELECT 1 FROM loans l WHERE l.copy_id = c.id AND l.' . self::OPEN_SQL . ')', null, false)
                ->orderBy('CAST(c.inventory_no AS INTEGER)', '', false)->limit(1)->get()->getRowArray();
            if (! $copy) {
                return t('Sorry, no copy of this book is available at the moment.');
            }

            return (int) $this->insert(['copy_id' => $copy['id'], 'member_id' => $member['id'], 'status' => 'reserved',
                'reserved_at' => datetime_now(), 'pickup_until' => $pickup]);
        });
        if (is_string($result)) {
            return $result;
        }
        $loan = $this->findLoan($result);
        audit('loan.reserved', 'member', (int) $member['id'], MemberModel::displayName($member), ['book' => self::bookLabel($loan), 'pickup_until' => $pickup]);
        $this->notifyMember($member, t('Reservation confirmed: {title}', ['title' => TitleModel::label($title)]), [
            'title' => t('Reservation confirmed'),
            'lines' => [t('you have reserved "{title}". Please pick it up by {date}; after that the reservation expires.',
                ['title' => TitleModel::label($title), 'date' => format_date($pickup)])],
        ]);
        $this->notifyAdmins($member, $title, $pickup);

        return $result;
    }

    /**
     * Lend a copy at the counter. If the copy is reserved for this member, the reservation is handed over;
     * otherwise the copy must be available. Returns true or an error message.
     */
    public function lend(array $copy, array $member): true|string
    {
        $due    = self::dueDate();
        $result = transaction(function () use ($copy, $member, $due): int|string {
            $open = $this->where('copy_id', $copy['id'])->whereIn('status', self::OPEN_STATUSES)->first();
            if ($open && ! ($open['status'] === 'reserved' && (int) $open['member_id'] === (int) $member['id'])) {
                return t('This copy is not available.');
            }
            if (! $open && ($problem = $this->borrowProblem($member, (int) $copy['title_id']))) {
                return $problem;
            }
            if ($open) {
                $this->update($open['id'], ['status' => 'lent', 'lent_at' => datetime_now(), 'due_at' => $due]);

                return (int) $open['id'];
            }

            return (int) $this->insert(['copy_id' => $copy['id'], 'member_id' => $member['id'], 'status' => 'lent',
                'lent_at' => datetime_now(), 'due_at' => $due]);
        });
        if (is_string($result)) {
            return $result;
        }
        audit('loan.lent', 'member', (int) $member['id'], MemberModel::displayName($member), ['book' => self::bookLabel($this->findLoan($result)), 'due_at' => $due]);

        return true;
    }

    /** Change a loan that is still in state $status; false if it changed meanwhile. */
    private function changeIf(array $loan, string $status, array $set): bool
    {
        $this->builder()->where('id', $loan['id'])->where('status', $status)->update($set);

        return $this->db->affectedRows() > 0;
    }

    /** Reserved → lent (the member picked up the book). */
    public function handOver(array $loan): bool
    {
        $due = self::dueDate();
        if (! $this->changeIf($loan, 'reserved', ['status' => 'lent', 'lent_at' => datetime_now(), 'due_at' => $due])) {
            return false;
        }
        audit('loan.lent', 'member', (int) $loan['member_id'] ?: null, self::memberLabel($loan), ['book' => self::bookLabel($loan), 'due_at' => $due]);

        return true;
    }

    public function returnLoan(array $loan): bool
    {
        if (! $this->changeIf($loan, 'lent', ['status' => 'returned', 'returned_at' => datetime_now()])) {
            return false;
        }
        audit('loan.returned', 'member', (int) $loan['member_id'] ?: null, self::memberLabel($loan), ['book' => self::bookLabel($loan)]);

        return true;
    }

    /** Cancel a reservation ($status 'cancelled'), or let it expire ('expired', by the system). */
    public function cancelReservation(array $loan, string $status = 'cancelled', ?array $by = null): bool
    {
        if (! $this->changeIf($loan, 'reserved', ['status' => $status])) {
            return false;
        }
        audit($status === 'expired' ? 'loan.expired' : 'loan.cancelled', 'member', (int) $loan['member_id'] ?: null,
            self::memberLabel($loan), ['book' => self::bookLabel($loan)], $by);

        return true;
    }

    /** Extend a loan by one loan period (counted from today or the due date, whichever is later). Returns the new due date. */
    public function extend(array $loan): ?string
    {
        $base = max(date('Y-m-d'), (string) $loan['due_at']);
        $due  = date('Y-m-d', strtotime($base . ' +' . self::setting('loan_days') . ' days'));
        if (! $this->changeIf($loan, 'lent', ['due_at' => $due, 'reminder_sent_at' => null, 'overdue_sent_at' => null])) {
            return null;
        }
        audit('loan.extended', 'member', (int) $loan['member_id'] ?: null, self::memberLabel($loan),
            ['book' => self::bookLabel($loan), 'due_at' => [(string) $loan['due_at'], $due]]);

        return $due;
    }

    /** Cancel all open reservations of a member (account removed, member deleted or anonymised). */
    public function cancelMemberReservations(int $memberId, ?array $by = null): void
    {
        foreach ($this->where('member_id', $memberId)->where('status', 'reserved')->findColumn('id') ?? [] as $id) {
            $this->cancelReservation($this->findLoan((int) $id), 'cancelled', $by);
        }
    }

    /** Detach a member from their closed loans (anonymisation): statistics stay, the reading history goes. */
    public function detachMemberHistory(int $memberId): void
    {
        $this->builder()->where('member_id', $memberId)->whereNotIn('status', self::OPEN_STATUSES)->update(['member_id' => null]);
    }

    // ------------------------------------------------------------------------------------------- mails and housekeeping

    /**
     * A new reservation: a mail to the administrators who chose to get one (Settings → Users). Failures are logged,
     * the reservation stands either way.
     */
    private function notifyAdmins(array $member, array $title, string $pickup): void
    {
        $content = [
            'title'    => t('New reservation'),
            'greeting' => t('Hello,'),
            'lines'    => [t('{member} (no. {no}) has reserved "{title}". Pick up by {date}.', [
                'member' => MemberModel::displayName($member), 'no' => (string) $member['member_no'],
                'title'  => TitleModel::label($title), 'date' => format_date($pickup),
            ])],
            'button'   => [t('Show reservations'), page_url('loans', ['view' => 'reserved'])],
            'note'     => t('You get this e-mail because it is switched on for you under Settings → Users.'),
        ];
        foreach (model(UserModel::class)->reservationRecipients() as $email) {
            if (! valid_email((string) $email)) {
                continue;
            }
            try {
                service('mailer')->send($email, t('New reservation: {title}', ['title' => TitleModel::label($title)]), $content);
            } catch (Throwable $ex) {
                log_error('Sending the reservation notice to an administrator failed', $ex);
            }
        }
    }

    /** Send a mail to a member (if they have an address). Failures are logged, never shown – returns success. */
    public function notifyMember(array $member, string $subject, array $content): bool
    {
        if (! valid_email((string) $member['email'])) {
            return false;
        }

        try {
            service('mailer')->send($member['email'], $subject, $content + ['greeting' => t('Hello {name},', ['name' => $member['first_name']])]);

            return true;
        } catch (Throwable $ex) {
            log_error('Sending mail to member #' . $member['id'] . ' failed', $ex);

            return false;
        }
    }

    /**
     * Housekeeping for lending (called by the hourly maintenance): expire reservations that weren't picked up,
     * send due-date reminders and overdue notices, detach old history from members.
     */
    public function maintenance(array $system): void
    {
        $today   = date('Y-m-d');
        $members = model(MemberModel::class);

        // E-mail to the borrower of $loan. A run sends at most Maintenance::MAX_MAILS and stops after
        // Maintenance::MAX_MAIL_FAILURES failures (mail server down?) – the rest follow with the next run, an hour later.
        $sent = $failed = 0;
        $mail = function (array $loan, string $subject, array $content) use (&$sent, &$failed, $members): bool {
            $member = $loan['member_id'] ? $members->findMember((int) $loan['member_id']) : null;
            if (! $member || ! valid_email((string) $member['email'])
                || $sent + $failed >= Maintenance::MAX_MAILS || $failed >= Maintenance::MAX_MAIL_FAILURES) {
                return false;
            }
            $ok = $this->notifyMember($member, $subject, $content);
            $ok ? $sent++ : $failed++;

            return $ok;
        };

        // 1. Reservations not picked up in time
        foreach ($this->where('status', 'reserved')->where('pickup_until <', $today)->findColumn('id') ?? [] as $id) {
            $this->cancelReservation($this->findLoan((int) $id), 'expired', $system);
        }

        // 2. Reminder shortly before the due date (once per loan period)
        $days = self::setting('reminder_days');
        if ($days > 0) {
            $ids = $this->where('status', 'lent')->where('reminder_sent_at', null)->where('due_at >=', $today)
                ->where('due_at <=', date('Y-m-d', strtotime("+{$days} days")))->findColumn('id') ?? [];
            foreach ($ids as $id) {
                $loan = $this->findLoan((int) $id);
                $vars = ['title' => TitleModel::label($loan), 'date' => format_date($loan['due_at'])];
                if ($mail($loan, t('Reminder: "{title}" is due on {date}', $vars), [
                    'title' => t('Return reminder'),
                    'lines' => [t('this is a friendly reminder that "{title}" is due back on {date}.', $vars)],
                    'note'  => t('If you have already returned the book, you can ignore this e-mail.'),
                ])) {
                    $this->update($id, ['reminder_sent_at' => datetime_now()]);
                }
            }
        }

        // 3. Overdue notice (once per loan period)
        $ids = $this->where('status', 'lent')->where('overdue_sent_at', null)->where('due_at <', $today)->findColumn('id') ?? [];
        foreach ($ids as $id) {
            $loan = $this->findLoan((int) $id);
            $vars = ['title' => TitleModel::label($loan), 'date' => format_date($loan['due_at'])];
            if ($mail($loan, t('Overdue: "{title}"', ['title' => $vars['title']]), [
                'title' => t('Book overdue'),
                'lines' => [t('"{title}" was due back on {date}. Please return it as soon as possible.', $vars)],
                'note'  => t('If you have already returned the book, you can ignore this e-mail.'),
            ])) {
                $this->update($id, ['overdue_sent_at' => datetime_now()]);
            }
        }

        // 4. Old lending history: keep the numbers, forget who borrowed what – in the loans and in the change log,
        //    whose lending entries name the member and the book
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . self::HISTORY_DAYS . ' days'));
        $this->builder()->where('member_id IS NOT NULL')->whereNotIn('status', self::OPEN_STATUSES)
            ->where('COALESCE(returned_at, created_at) <', $cutoff)->update(['member_id' => null]);
        model(AuditModel::class)->deleteLoanEntriesBefore($cutoff);
    }
}
