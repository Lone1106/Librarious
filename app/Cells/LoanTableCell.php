<?php

declare(strict_types=1);

namespace App\Cells;

use CodeIgniter\View\Cells\Cell;

/** A short table of loans on the dashboard: book, member, a date (template: loan_table.php). */
class LoanTableCell extends Cell
{
    /** @var list<array> loans with copy, title and member (LoanModel::waitingForPickup() …) */
    public array $loans = [];

    /** Which date to show: pickup_until or due_at. */
    public string $dateKey = 'due_at';

    /** Text when there are no loans. */
    public string $empty = '';
}
