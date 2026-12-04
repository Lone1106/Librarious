<?php

declare(strict_types=1);

namespace App\Cells;

use App\Models\LoanModel;
use CodeIgniter\View\Cells\Cell;

/**
 * One of the member's own books on "My loans" with cover, title and – depending on $kind – the due date ('lent'),
 * the pickup date with a cancel button ('reserved') or how it ended ('history') (template: loan_item.php).
 */
class LoanItemCell extends Cell
{
    public array $loan = [];

    public string $kind = 'lent';

    /** Badge state (overdue, returned …) or ''. */
    public string $badge = '';

    public string $text = '';

    public function mount(): void
    {
        $loan = $this->loan;
        [$this->badge, $this->text] = match ($this->kind) {
            'lent'     => [LoanModel::state($loan) === 'overdue' ? 'overdue' : '', t('Due back on {date}', ['date' => format_date($loan['due_at'])])],
            'reserved' => ['', t('Ready for pickup – please collect it by {date}.', ['date' => format_date($loan['pickup_until'])])],
            default    => [$loan['status'], format_date($loan['returned_at'] ?? $loan['lent_at'] ?? $loan['reserved_at'])],
        };
    }
}
