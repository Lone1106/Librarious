<?php

declare(strict_types=1);

namespace App\Cells;

use App\Models\LoanModel;
use CodeIgniter\View\Cells\Cell;

/**
 * A horizontal shelf with heading and arrows – a Swiper slider, see public/assets/js/reader.js (template: shelf.php).
 * $kind: 'books' (covers with availability), 'loans' (a member's own books with due dates) or 'list' (small cover +
 * text, two per slide). $moreUrl adds a last "Show all" slide. Without JavaScript the list simply scrolls sideways.
 */
class ShelfCell extends Cell
{
    public string $id = '';

    public string $title = '';

    public string $subtitle = '';

    public ?string $moreUrl = null;

    /** @var list<array> titles, or loans for 'loans' */
    public array $books = [];

    public string $kind = 'books';

    public function mount(): void
    {
        if ($this->kind !== 'loans') {
            return;
        }
        foreach ($this->books as &$loan) {
            $state                = LoanModel::state($loan);
            $loan['_status']      = match ($state) {
                'reserved' => t('Pick up by {date}', ['date' => format_date($loan['pickup_until'])]),
                'overdue'  => t('Overdue since {date}', ['date' => format_date($loan['due_at'])]),
                default    => t('Due back on {date}', ['date' => format_date($loan['due_at'])]),
            };
            $loan['_statusClass'] = 'avail-' . match ($state) { 'overdue' => 'late', 'reserved' => 'ready', default => 'mine' };
        }
    }
}
