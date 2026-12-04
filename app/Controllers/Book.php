<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\CopyModel;
use App\Models\LoanModel;
use App\Models\MemberModel;
use App\Models\TitleModel;

/**
 * Book details with its copies.
 *   Members (and staff linked to a member): reserve a copy, cancel their own reservation.
 *   Administrators: lend at the counter, hand over reservations, take back, extend, manage copies, delete.
 * Anyone linked to a member may POST here (see Auth::pageAllowed()), so every action checks its own permission.
 */
class Book extends BaseController
{
    public function show(?string $ref = null)
    {
        $titles = model(TitleModel::class);
        $title  = $titles->findByReference($ref ?? (query('slug') ?: query('id')));
        if (! $title) {
            flash('error', t('Book not found.'));

            return $this->redirectTo('books');
        }
        $id = (int) $title['id'];
        // Opened by number (older link) while books have readable addresses → show that one
        if (! $this->isPost() && ($ref === null || ctype_digit($ref)) && $title['slug']) {
            return $this->redirectTo('book', ['id' => $id]);
        }
        if ($this->isPost()) {
            return $this->action($title);
        }

        // In the member view staff see the page as members do (no copies, lending, history)
        $reader  = reader_mode();
        $admin   = $this->auth->isAdmin() && ! $reader;
        $staff   = $this->auth->isStaff() && ! $reader;
        $me      = $this->auth->member();
        $loans   = model(LoanModel::class);
        $copies  = model(CopyModel::class)->ofTitle($id);
        $available = array_values(array_filter($copies, static fn ($c) => ! $c['loan_id']));
        $nextDue = null;
        foreach ($copies as $c) {
            if ($c['loan_status'] === 'lent' && ($nextDue === null || $c['due_at'] < $nextDue)) {
                $nextDue = $c['due_at'];
            }
        }
        // Reader layout (member accounts, member view): more books by the same author and genre below the details

        return view('pages/book', [
            'title'       => $title['title'],
            'book'        => $title,
            'active'      => 'books',
            'showHeading' => ! $reader,
            'reader'      => $reader,
            'admin'       => $admin,
            'staff'       => $staff,
            'me'          => $me,
            'copies'      => $copies,
            'available'   => $available,
            'nextDue'     => $nextDue,
            // The signed-in member's own open loan of this book, and why they can't reserve it (if so)
            'myLoan'        => $me ? $loans->memberLoanOfTitle((int) $me['id'], $id) : null,
            'borrowProblem' => $me && $available ? $loans->borrowProblem($me, $id) : null,
            // For lending at the counter
            'borrowers'  => $admin && $available ? model(MemberModel::class)->borrowers() : [],
            'history'    => $staff ? $loans->titleHistory($id) : [],
            'openLoans'  => $admin ? $titles->openLoans($id) : 0,
            'sameAuthor' => $reader && trim((string) $title['authors']) !== '' ? $titles->sameAuthor($title, SHELF_MAX) : [],
            'sameGenre'  => $reader && (string) $title['genre'] !== '' ? $titles->sameGenre($title, SHELF_MAX) : [],
        ]);
    }

    private function action(array $title)
    {
        $id     = (int) $title['id'];
        $action = post('action');
        $admin  = $this->auth->isAdmin();
        $me     = $this->auth->member();
        $loans  = model(LoanModel::class);
        $back   = fn () => $this->redirectTo('book', ['id' => $id]);

        // Loan actions refer to a loan of this book
        $loan = post('loan_id') !== '' ? $loans->findLoan((int) post('loan_id')) : null;
        if ($loan && (int) $loan['title_id'] !== $id) {
            $loan = null;
        }

        if ($action === 'reserve' && $me) {
            $result = $loans->reserve($me, $title);
            is_int($result)
                ? flash('success', t('Reserved. Please pick up the book by {date}.', ['date' => format_date($loans->findLoan($result)['pickup_until'])]))
                : flash('error', $result);

            return $back();
        }
        if ($action === 'cancel' && $loan && ($admin || ($me && (int) $loan['member_id'] === (int) $me['id']))) {
            $loans->cancelReservation($loan)
                ? flash('success', t('The reservation has been cancelled.'))
                : flash('error', t('This reservation no longer exists.'));

            return $back();
        }
        if (! $admin) {
            flash('error', t('You do not have permission for this action.'));

            return $back();
        }

        $copies = model(CopyModel::class);

        switch ($action) {
            case 'lend':
                $copy   = $copies->findCopy((int) post('copy_id'));
                $member = model(MemberModel::class)->findMember((int) post('member_id'));
                if (! $copy || (int) $copy['title_id'] !== $id || ! $member) {
                    flash('error', t('Please choose a copy and a member.'));
                    break;
                }
                $result = $loans->lend($copy, $member);
                $result === true
                    ? flash('success', t('Lent to {name} until {date}.', ['name' => member_name($member), 'date' => format_date(LoanModel::dueDate())]))
                    : flash('error', $result);
                break;

            case 'hand_over':
                $loan && $loans->handOver($loan)
                    ? flash('success', t('Handed over. Due back on {date}.', ['date' => format_date(LoanModel::dueDate())]))
                    : flash('error', t('This reservation no longer exists.'));
                break;

            case 'return':
                $loan && $loans->returnLoan($loan)
                    ? flash('success', t('Returned: no. {no} is available again.', ['no' => $loan['inventory_no']]))
                    : flash('error', t('This loan is already closed.'));
                break;

            case 'extend':
                $due = $loan ? $loans->extend($loan) : null;
                $due ? flash('success', t('Extended until {date}.', ['date' => format_date($due)])) : flash('error', t('This loan is already closed.'));
                break;

            case 'add_copies':
                $count = post('count');
                if ($error = $this->validationErrors(['count' => $count], ['count' => self::copiesRule()])['count'] ?? null) {
                    flash('error', $error);
                    break;
                }
                $numbers = $copies->addCopies($id, (int) $count, mb_substr(post('note'), 0, 200));
                audit('copy.added', 'book', $id, title_label($title), ['copies' => implode(', ', $numbers)]);
                flash('success', t('Copies added. Inventory number(s): {numbers}', ['numbers' => implode(', ', $numbers)]));
                break;

            case 'delete_copy':
                $copy = $copies->findCopy((int) post('copy_id'));
                if (! $copy || (int) $copy['title_id'] !== $id || ! $copies->deleteCopy($copy)) {
                    flash('error', t('Copies that are reserved or lent cannot be removed.'));
                    break;
                }
                audit('copy.deleted', 'book', $id, title_label($title), ['copies' => $copy['inventory_no']]);
                flash('success', t('Copy no. {no} removed.', ['no' => $copy['inventory_no']]));
                break;

            case 'delete_title':
                if (! model(TitleModel::class)->deleteTitle($title)) {
                    flash('error', t('This book still has reserved or lent copies. Close those loans first.'));
                    break;
                }
                flash('success', t('Book "{title}" deleted.', ['title' => title_label($title)]));

                return $this->redirectTo('books');
        }

        return $back();
    }

    /** Number of copies to add: 1–50. */
    public static function copiesRule(): array
    {
        return ['rules' => 'required|is_natural_no_zero|less_than_equal_to[50]', 'errors' => array_fill_keys(
            ['required', 'is_natural_no_zero', 'less_than_equal_to'], t('Please enter a number between {min} and {max}.', ['min' => 1, 'max' => 50]))];
    }
}
