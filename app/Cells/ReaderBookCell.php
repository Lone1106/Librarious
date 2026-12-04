<?php

declare(strict_types=1);

namespace App\Cells;

use CodeIgniter\View\Cells\Cell;

/**
 * A book in the reader front end as cover + title + author (template: reader_book.php): with its availability as a
 * pill on the cover, or with a status line below (a member's own loans).
 */
class ReaderBookCell extends Cell
{
    /** A title row with copy counts, or a loan row (with title_id). */
    public array $book = [];

    public bool $showAvailability = false;

    public string $status = '';

    /** avail-ready, avail-late, avail-mine … */
    public string $statusClass = '';
}
