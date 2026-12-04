<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

// Old long address (index.php?p=…, e.g. from an older e-mail) while short ones work → show the short one
if (pretty_urls() && !is_post() && str_ends_with((string)strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?'), 'index.php')) {
    $params = $_GET;
    $target = is_string($params['p'] ?? null) && preg_match('/^[a-z_-]+$/', $params['p'])
        ? page_url(str_replace('-', '_', $params['p']), array_diff_key($params, ['p' => 1]))
        : base_path();
    header('Location: ' . $target, true, 302);
    exit;
}

// No page given (the site address itself): the start page – catalogue for members, dashboard for staff.
// Short addresses name the page with "-" (/my-loans), the files use "_" (my_loans.php).
$page = $_GET['p'] ?? (current_user() ? home_page() : 'dashboard');
$page = is_string($page) ? str_replace('-', '_', $page) : $page;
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
