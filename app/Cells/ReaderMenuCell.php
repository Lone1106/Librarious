<?php

declare(strict_types=1);

namespace App\Cells;

use App\Models\LoanModel;
use CodeIgniter\View\Cells\Cell;

/** The account menu in the reader layout, with the number of the member's open loans (template: reader_menu.php). */
class ReaderMenuCell extends Cell
{
    /** Page name of the highlighted item. */
    public string $active = '';

    public array $user = [];

    public int $open = 0;

    /** Staff in the member view: a way back instead of "My account" (theirs is a staff page). */
    public bool $preview = false;

    public bool $linked = false;

    public function mount(): void
    {
        $auth          = service('auth');
        $this->user    = $auth->user() ?? [];
        $member        = $auth->member();
        $this->open    = $member ? model(LoanModel::class)->memberOpenLoans((int) $member['id']) : 0;
        $this->preview = $auth->inMemberView();
        $this->linked  = $member !== null;
    }
}
