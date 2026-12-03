<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

$page = $_GET['p'] ?? 'dashboard';
$public = ['login', 'verify', 'setup', 'set_password'];

if (!is_string($page) || !preg_match('/^[a-z_]+$/', $page) || !is_file(__DIR__ . "/src/pages/$page.php")) {
    http_response_code(404);
    exit('Page not found.');
}

if (user_count() === 0 && $page !== 'setup') {
    redirect('setup');
}

if (!in_array($page, $public, true)) {
    if (!current_user()) {
        redirect('login');
    }
    // Roles: see page_allowed() in src/auth.php
    if (!page_allowed($page, is_post())) {
        if ($page === 'member_edit' && query('id') !== '' && is_staff()) {
            redirect('member_view', ['id' => query('id')]);
        }
        if ($page !== 'dashboard') { // the default page – members simply land in the catalogue
            flash('error', t('You do not have permission for this action.'));
        }
        redirect(home_page());
    }
    schedule_maintenance(); // housekeeping, after this page has been sent
}

if (is_post()) {
    verify_csrf();
}

require __DIR__ . "/src/pages/$page.php";
