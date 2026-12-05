<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\LoanModel;
use App\Models\MemberModel;
use App\Models\TitleModel;
use Config\Librarious;

/** Start page for staff: numbers, reservations waiting for pickup, overdue books, new books, member hints. */
class Dashboard extends BaseController
{
    public function index()
    {
        $loans   = model(LoanModel::class);
        $members = model(MemberModel::class);
        $admin   = $this->auth->isAdmin();

        return view('pages/dashboard', [
            'title'               => t('Dashboard'),
            'active'              => 'dashboard',
            'admin'               => $admin,
            'stats'               => $loans->dashboardStats(),
            'pickups'             => $loans->waitingForPickup(8),
            'overdue'             => $loans->overdue(8),
            'recentBooks'         => model(TitleModel::class)->newest(6),
            'missingPrivacyCount' => $members->missingPrivacyCount(),
            'retentionDue'        => $admin ? $members->retentionDueCount() : 0,
            'exposure'            => $admin ? $this->exposureCheckUrls() : null,
        ]);
    }

    /**
     * Addresses of the app's private files as seen from the web: the admin's browser requests them
     * (public/assets/js/exposure.js) and shows a warning for each one that can be downloaded – the case when the app
     * folder itself is the web root and the web server ignores .htaccess files. The configuration (.env) lies in the app
     * folder; the database only if its folder is inside it ('data' is null otherwise).
     *
     * @return array{data: ?string, env: string}
     */
    private function exposureCheckUrls(): array
    {
        // The app folder's address: the base path without "public/" if that is part of the visible addresses
        $base     = rtrim((string) parse_url(base_url(), PHP_URL_PATH), '/') . '/';
        $rootPath = str_ends_with($base, '/public/') ? substr($base, 0, -strlen('public/')) : $base;
        $dataDir  = str_replace('\\', '/', config(Librarious::class)->dataDir());
        $root     = str_replace('\\', '/', rtrim(ROOTPATH, '/\\'));
        $data     = null;
        if (str_starts_with($dataDir . '/', $root . '/')) {
            $data = $rootPath . implode('/', array_map('rawurlencode', explode('/', substr($dataDir, strlen($root) + 1)))) . '/librarious.sqlite';
        }

        return ['data' => $data, 'env' => $rootPath . '.env'];
    }
}
