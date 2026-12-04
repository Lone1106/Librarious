<?php

declare(strict_types=1);

namespace App\Cells;

use CodeIgniter\View\Cells\Cell;

/**
 * One-button form for a loan action (hand over, return, extend, cancel), posted to the current page
 * (template: loan_button.php). $confirm asks first; $confirmButton labels the dialog's confirm button (default: $label).
 */
class LoanButtonCell extends Cell
{
    public string $action = '';

    public int $loanId = 0;

    public string $label = '';

    public string $class = '';

    public string $confirm = '';

    public string $confirmButton = '';
}
