<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\LoanModel;

/**
 * Loans for staff: reservations waiting for pickup, lent books, overdue books and the history. Actions (hand over,
 * return, extend, cancel) are for administrators only (read-only staff can't POST here).
 * mine(): the signed-in member's reservations, borrowed books and history.
 */
class Loans extends BaseController
{
    private const PER_PAGE = 25;

    public const VIEWS = ['reserved' => 'Reservations', 'lent' => 'Lent', 'overdue' => 'Overdue', 'history' => 'History'];

    public function index()
    {
        $loans = model(LoanModel::class);
        $view  = isset(self::VIEWS[query('view')]) ? query('view') : 'lent';
        $q     = mb_substr(query('q'), 0, 100);

        if ($this->isPost()) {
            $loan = $loans->findLoan((int) post('loan_id'));
            $done = match ($loan ? post('action') : '') {
                'hand_over' => $loans->handOver($loan) ? t('Handed over. Due back on {date}.', ['date' => format_date(LoanModel::dueDate())]) : null,
                'return'    => $loans->returnLoan($loan) ? t('Returned: no. {no} is available again.', ['no' => $loan['inventory_no']]) : null,
                'extend'    => ($due = $loans->extend($loan)) ? t('Extended until {date}.', ['date' => format_date($due)]) : null,
                'cancel'    => $loans->cancelReservation($loan) ? t('The reservation has been cancelled.') : null,
                default     => null,
            };
            $done ? flash('success', $done) : flash('error', t('This loan has already been changed. Please check the list.'));

            return $this->redirectTo('loans', array_filter(['view' => $view, 'q' => $q]));
        }

        $list  = $loans->listQuery($view, $q);
        $total = $list->countAllResults(false);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min($pages, max(1, (int) query('page')));

        return view('pages/loans', [
            'title'  => t('Loans'),
            'active' => 'loans',
            'view'   => $view,
            'q'      => $q,
            'total'  => $total,
            'loans'  => $loans->listPage($list, $view, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'pagination' => service('pager')->makeLinks($page, self::PER_PAGE, $total, 'librarious'),
            'counts' => $loans->tabCounts(),
            'admin'  => $this->auth->isAdmin(),
        ]);
    }

    public function mine()
    {
        $me = $this->auth->member();
        if (! $me) {
            flash('error', t('Your account is not linked to a member.'));

            return $this->redirectHome();
        }
        $loans = model(LoanModel::class);

        if ($this->isPost() && post('action') === 'cancel') {
            $loan = $loans->findLoan((int) post('loan_id'));
            $ok   = $loan && (int) $loan['member_id'] === (int) $me['id'] && $loans->cancelReservation($loan);
            $ok ? flash('success', t('The reservation has been cancelled.')) : flash('error', t('This reservation no longer exists.'));

            return $this->redirectTo('my_loans');
        }

        $open = $loans->memberLoans((int) $me['id'], true);

        return view('pages/my_loans', [
            'title'    => t('My loans'),
            'active'   => 'my_loans',
            'reserved' => array_filter($open, static fn ($l) => $l['status'] === 'reserved'),
            'lent'     => array_filter($open, static fn ($l) => $l['status'] === 'lent'),
            'history'  => $loans->memberLoans((int) $me['id'], false, 20),
        ]);
    }
}
