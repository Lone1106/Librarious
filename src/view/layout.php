<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Page layout: <head> with stylesheets/scripts, the app shell (sidebar + main) and the login page frame.
 * Icons: src/view/icons.php · Form helpers: src/view/forms.php
 */

/**
 * Stylesheets in load order. Each file covers one area – see the header comment in each file.
 * Order matters: tokens first, then base styles, then layout and components.
 */
const STYLESHEETS = [
    'fonts', 'tokens', 'tokens-dark', 'base', 'accessibility',
    'layout', 'sidebar', 'mobile-nav', 'auth',
    'buttons', 'forms', 'upload', 'cards', 'tables', 'feedback', 'dialog', 'import', 'audit', 'books', 'reader',
];

/** Scripts (all small, independent, loaded with defer). */
const SCRIPTS = ['theme', 'confirm', 'forms', 'nav', 'upload', 'exposure'];

/** URL of a file in assets/ with its modification time as cache buster. */
function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . $path;
    return base_path() . 'assets/' . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Theme chosen by the user (cookie set by assets/js/theme.js): 'light', 'dark' or '' = follow the system. */
function theme(): string
{
    $t = $_COOKIE['librarious_theme'] ?? '';
    return in_array($t, ['light', 'dark'], true) ? $t : '';
}

/** $css / $js: extra files in assets/ for one layout (e.g. the reader's slider), loaded after the common ones. */
function html_head(string $title, array $css = [], array $js = []): void
{
    ?><!DOCTYPE html>
<html lang="<?= e(lang()) ?>"<?= theme() ? ' data-theme="' . theme() . '"' : '' ?> style="<?= e(accent_css()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="<?= theme() ?: 'light dark' ?>">
    <meta name="theme-color" content="<?= e(primary_color()) ?>">
    <title><?= e($title) ?> · <?= e(club_name()) ?></title>
    <link rel="preload" href="<?= e(base_path()) ?>assets/fonts/instrument-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
<?php foreach (STYLESHEETS as $sheet): ?>
    <link rel="stylesheet" href="<?= e(asset("css/$sheet.css")) ?>">
<?php endforeach; ?>
<?php foreach ($css as $file): ?>
    <link rel="stylesheet" href="<?= e(asset($file)) ?>">
<?php endforeach; ?>
    <link rel="icon" type="image/png" href="<?= e(asset('favicon/favicon-96x96.png')) ?>" sizes="96x96">
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('favicon/favicon.svg')) ?>">
    <link rel="shortcut icon" href="<?= e(asset('favicon/favicon.ico')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(asset('favicon/apple-touch-icon.png')) ?>">
    <link rel="manifest" href="<?= e(asset('favicon/site.webmanifest')) ?>">
<?php foreach (SCRIPTS as $script): ?>
    <script src="<?= e(asset("js/$script.js")) ?>" defer></script>
<?php endforeach; ?>
<?php foreach ($js as $file): ?>
    <script src="<?= e(asset($file)) ?>" defer></script>
<?php endforeach; ?>
</head>
<?php
}

function render_flashes(): void
{
    foreach (take_flashes() as [$type, $msg]) {
        // Errors interrupt screen readers (alert), everything else is announced politely (status)
        $role = $type === 'error' ? 'alert' : 'status';
        echo '<div class="alert alert-' . e($type) . '" role="' . $role . '">' . e($msg) . '</div>';
    }
}

function club_brand(): void
{
    $logo = logo_url();
    ?>
    <div class="brand">
        <?php if ($logo): ?>
            <img src="<?= e($logo) ?>" alt="">
        <?php else: ?>
            <span class="brand-initial"><?= e(mb_strtoupper(mb_substr(club_name(), 0, 1))) ?></span>
        <?php endif; ?>
        <span class="brand-name"><?= e(club_name()) ?></span>
    </div>
    <?php
}

function credit(): string
{
    // Same text in every language on purpose. The logo (janrei.de) is drawn in the footer's text colour, so it suits
    // the light and the dark theme and takes the accent colour on hover like the text.
    return '<a href="https://janrei.de" target="_blank" rel="noopener noreferrer">Made by '
         . '<svg class="credit-logo" viewBox="0 0 550 550" role="img" aria-label="Jan" focusable="false">'
         . '<path fill="currentColor" fill-rule="evenodd" transform="matrix(2.583905 0 0 3.319226 -507.897094 -513.324357)" '
         . 'd="M239.133,287.213L239.133,320.353L196.562,320.353L196.562,287.213L239.133,287.213ZM239.133,287.213L239.133,254.073L196.562,254.073L196.562,187.792L239.133,187.792L239.133,220.932L281.704,220.932L281.704,187.792L239.133,187.792L239.133,154.652L366.847,154.652L366.847,187.792L324.276,187.792L324.276,220.932L366.847,220.932L366.847,187.792L409.418,187.792L409.418,254.073L366.847,254.073L366.847,287.213L324.276,287.213L324.276,254.073L281.704,254.073L281.704,287.213L239.133,287.213ZM324.276,287.213L324.276,320.353L281.704,320.353L281.704,287.213L324.276,287.213ZM366.847,287.213L409.418,287.213L409.418,320.353L388.15,303.783L366.881,320.353L366.847,320.353L366.847,287.213Z"/></svg>'
         . '<span class="visually-hidden"> (' . e(t('opens in a new tab')) . ')</span></a>';
}

/** Links to the imprint and privacy policy, as far as they are set (Settings → Legal notices). Empty string if none. */
function legal_links(): string
{
    $links = '';
    foreach (LEGAL_LINKS as $key => $label) {
        $href = setting($key);
        if ($href !== '' && valid_web_url($href)) {
            $links .= '<a href="' . e($href) . '" target="_blank" rel="noopener noreferrer">' . e(t($label))
                    . '<span class="visually-hidden"> (' . e(t('opens in a new tab')) . ')</span></a>';
        }
    }
    return $links === '' ? '' : '<nav class="legal-links" aria-label="' . e(t('Legal notices')) . '">' . $links . '</nav>';
}

/** Dark mode toggle button (state is handled by assets/js/theme.js). */
function theme_toggle(string $extraClass = ''): string
{
    return '<button type="button" class="icon-btn theme-toggle ' . e($extraClass) . '" data-theme-toggle aria-pressed="false" '
         . 'aria-label="' . e(t('Dark mode')) . '" title="' . e(t('Dark mode')) . '">'
         . icon('moon', 'i-moon') . icon('sun', 'i-sun') . '</button>';
}

/**
 * Header for pages behind the login. Member accounts get the reader layout (src/view/reader.php).
 * $showHeading = false: the page prints its own <h1> (reader layout only).
 */
function layout_header(string $title, string $active = '', bool $showHeading = true): void
{
    if (reader_mode()) {
        reader_header($title, $active, $showHeading);
        return;
    }
    $user = current_user();
    // Menu: users only see what they are allowed to open (see page_allowed() in src/auth.php)
    $borrower = current_member() !== null;
    $library = match (true) {
        is_admin()             => ['dashboard' => t('Dashboard'), 'books' => t('Books'), 'loans' => t('Loans'),
                                   'members' => t('Members'), 'trash' => t('Recycle bin')],
        $user['role'] === 'viewer' => ['dashboard' => t('Dashboard'), 'books' => t('Books'), 'loans' => t('Loans'), 'members' => t('Members')],
        default                => ['books' => t('Books')],
    };
    if ($borrower) {
        $library['my_loans'] = t('My loans');
    }
    $groups = [t('Library') => $library];
    $groups[t('Settings')] = is_admin() ? [
        'settings' => t('General'),
        'genres'   => t('Genres'),
        'users'    => t('Users'),
        'log'      => t('Change log'),
        'account'  => t('My account'),
    ] : ['account' => t('My account')];
    html_head($title);
    ?>
<body>
<a class="skip-link" href="#main"><?= e(t('Skip to content')) ?></a>
<header class="topbar">
    <button type="button" class="icon-btn" data-nav-toggle aria-controls="sidebar" aria-expanded="false" aria-label="<?= e(t('Open menu')) ?>"><?= icon('menu') ?></button>
    <a href="<?= e(url(home_page())) ?>" class="brand-link"><?php club_brand(); ?></a>
</header>
<div class="nav-backdrop" data-nav-close></div>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-top">
            <a href="<?= e(url(home_page())) ?>" class="brand-link"><?php club_brand(); ?></a>
            <button type="button" class="icon-btn sidebar-close" data-nav-close aria-label="<?= e(t('Close menu')) ?>"><?= icon('close') ?></button>
        </div>
        <nav aria-label="<?= e(t('Main navigation')) ?>">
            <?php $g = 0; foreach ($groups as $groupLabel => $items): $g++; ?>
                <div class="nav-group" role="group" aria-labelledby="nav-group-<?= $g ?>">
                    <h2 class="nav-heading" id="nav-group-<?= $g ?>"><?= e($groupLabel) ?></h2>
                    <?php foreach ($items as $page => $label): ?>
                        <a href="<?= e(url($page)) ?>" class="<?= $active === $page ? 'active' : '' ?>"<?= $active === $page ? ' aria-current="page"' : '' ?>>
                            <?= icon($page) ?><span><?= e($label) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            <div class="user-chip">
                <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'] ?? '?', 0, 1))) ?></span>
                <span class="user-name"><span class="visually-hidden"><?= e(t('Signed in as')) ?> </span><strong><?= e($user['name'] ?? '') ?></strong></span>
            </div>
            <div class="sidebar-actions">
                <?= theme_toggle() ?>
                <form method="post" action="<?= e(url('logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="icon-btn sign-out" title="<?= e(t('Sign out')) ?>" aria-label="<?= e(t('Sign out')) ?>"><?= icon('logout') ?></button>
                </form>
            </div>
        </div>
    </aside>
    <div class="main-col">
    <main class="content" id="main" tabindex="-1">
        <h1><?= e($title) ?></h1>
        <?php render_flashes(); ?>
<?php
}

function layout_footer(): void
{
    if (reader_mode()) {
        reader_footer();
        return;
    }
    ?>
    </main>
    <footer class="credit"><?= credit() ?></footer>
    </div>
</div>
<?php confirm_dialog(); ?>
</body>
</html>
<?php
}

/** The confirmation modal used by forms with data-confirm (see assets/js/confirm.js). */
function confirm_dialog(): void
{
    ?>
<dialog id="confirm-dialog" class="dialog" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-message">
    <div class="dialog-body">
        <h2 id="confirm-dialog-title" class="dialog-title"><?= e(t('Please confirm')) ?></h2>
        <p id="confirm-dialog-message" class="dialog-message" data-confirm-message></p>
    </div>
    <div class="dialog-actions">
        <button type="button" class="btn btn-ghost" data-confirm-cancel><?= e(t('Cancel')) ?></button>
        <button type="button" class="btn btn-primary" data-confirm-ok><?= e(t('Yes')) ?></button>
    </div>
</dialog>
<?php
}

/** Header for login / 2FA / setup pages. */
function auth_header(string $title): void
{
    html_head($title);
    ?>
<body class="auth">
<a class="skip-link" href="#main"><?= e(t('Skip to content')) ?></a>
<?= theme_toggle('auth-theme') ?>
<div class="auth-wrap">
    <?php club_brand(); ?>
    <main class="card" id="main" tabindex="-1">
        <h1><?= e($title) ?></h1>
        <?php render_flashes(); ?>
<?php
}

function auth_footer(): void
{
    ?>
    </main>
</div>
<footer class="credit"><?= legal_links() ?><?= credit() ?></footer>
</body>
</html>
<?php
}

/** Page links for paginated lists. */
function render_pagination(string $page, int $current, int $pages, array $params = []): void
{
    if ($pages <= 1) {
        return;
    }
    echo '<nav class="pagination" aria-label="' . e(t('Pages')) . '">';
    for ($i = 1; $i <= $pages; $i++) {
        echo '<a href="' . e(url($page, ['page' => $i] + $params)) . '"' . ($i === $current ? ' aria-current="page"' : '') . '>'
           . '<span class="visually-hidden">' . e(t('Page')) . ' </span>' . $i . '</a>';
    }
    echo '</nav>';
}

/** Book cover, or a placeholder with the title. $size: 'sm' (lists) or 'lg' (detail page). */
function book_cover(array $title, string $size = 'sm'): string
{
    $url = cover_url($title);
    if ($url) {
        return '<img class="cover cover-' . e($size) . '" src="' . e($url) . '" alt="" loading="lazy">';
    }
    return '<span class="cover cover-' . e($size) . ' cover-placeholder" aria-hidden="true"><span>' . e(mb_strimwidth((string)$title['title'], 0, 60, '…')) . '</span></span>';
}

/**
 * Small one-button form for a loan action (hand over, return, extend, cancel). Posts to the current page.
 * $confirm asks first; $confirmButton labels the dialog's confirm button (default: $label).
 */
function loan_button(string $action, int $loanId, string $label, string $class = '', string $confirm = '', string $confirmButton = ''): void
{
    ?>
    <form method="post"<?= $confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '' ?><?= $confirmButton !== '' ? ' data-confirm-button="' . e($confirmButton) . '"' : '' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="loan_id" value="<?= $loanId ?>">
        <button type="submit" class="btn btn-sm <?= e($class) ?>"><?= e($label) ?></button>
    </form>
    <?php
}
