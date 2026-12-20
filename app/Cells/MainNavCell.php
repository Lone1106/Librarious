<?php

declare(strict_types=1);

namespace App\Cells;

use CodeIgniter\View\Cells\Cell;

/**
 * The sidebar menu of the staff layout (template: main_nav.php). Users only see the pages they may open
 * (see Auth::pageAllowed()).
 */
class MainNavCell extends Cell
{
    /** Page name of the highlighted item. */
    public string $active = '';

    /** @var array<string, array<string, string>> group label => [page => label] */
    public array $groups = [];

    public function mount(): void
    {
        $auth    = service('auth');
        $library = match (true) {
            $auth->isAdmin() => ['dashboard' => t('Dashboard'), 'books' => t('Books'), 'loans' => t('Loans'),
                'members' => t('Members'), 'trash' => t('Recycle bin')],
            $auth->isStaff() => ['dashboard' => t('Dashboard'), 'books' => t('Books'), 'loans' => t('Loans'), 'members' => t('Members')],
            default          => ['books' => t('Books')],
        };
        if ($auth->member() !== null) {
            $library['my_loans'] = t('My loans');
        }
        if ($auth->isStaff()) {
            $library['member_preview'] = t('Member view');
        }
        // "My account" is not in the menu: the name at the bottom of the sidebar links to it (layouts/staff.php)
        $this->groups = [t('Library') => $library];
        if ($auth->isAdmin()) {
            $this->groups[t('Settings')] = [
                'settings' => t('General'),
                'genres'   => t('Genres'),
                'users'    => t('Users'),
                'log'      => t('Change log'),
            ];
        }
    }
}
